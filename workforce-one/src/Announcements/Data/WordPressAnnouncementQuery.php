<?php
namespace WorkforceOne\Announcements\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for AnnouncementQuery (3.31.205). */
final class WordPressAnnouncementQuery implements AnnouncementQuery
{
    private const COLS = 'a.id,a.title,LEFT(a.body,400) body,a.photo_id,a.pdf_id,a.important,a.confirm_by,a.show_until,a.audience,a.scope,a.author_name,a.author_title,a.author_employee_id,a.sent_at,a.round,a.round_at,a.version,p.added_why,p.added_at,r.opened_at,r.confirmed_at';

    /** @var \wpdb */
    private $db;
    /** @var string */
    private $a;
    /** @var string */
    private $p;
    /** @var string */
    private $r;
    /** @var string */
    private $e;
    /** @var string */
    private $d;

    public function __construct(\wpdb $db, string $employeesTable)
    {
        $this->db = $db;
        $this->a = $db->prefix . 'ews_announcements';
        $this->p = $db->prefix . 'ews_announcement_people';
        $this->r = $db->prefix . 'ews_announcement_reads';
        $this->e = $employeesTable !== '' ? $employeesTable : $db->prefix . 'ews_employees';
        $this->d = $db->prefix . 'ews_departments';
    }

    /** Sent to this person and still shown; %d: the employee, %s: today. */
    private function from(): string
    {
        return "FROM {$this->p} p JOIN {$this->a} a ON a.id=p.announcement_id AND a.status='sent'
            LEFT JOIN {$this->r} r ON r.announcement_id=a.id AND r.employee_id=p.employee_id AND r.round=a.round
            WHERE p.employee_id=%d AND p.state='in' AND (a.show_until IS NULL OR a.show_until>=%s)";
    }

    public function mine(int $employeeId, string $filter, string $today, int $limit, int $offset): array
    {
        $w = ' AND NOT (a.important=1 AND r.confirmed_at IS NULL)';
        if ($filter === 'unread') $w .= ' AND r.id IS NULL';
        elseif ($filter === 'important') $w .= ' AND a.important=1';
        return (array) $this->db->get_results($this->db->prepare('SELECT ' . self::COLS . ' ' . $this->from() . $w . ' ORDER BY a.sent_at DESC,a.id DESC LIMIT %d OFFSET %d', $employeeId, $today, $limit, $offset));
    }

    public function waitingFor(int $employeeId, string $today): array
    {
        return (array) $this->db->get_results($this->db->prepare('SELECT ' . self::COLS . ' ' . $this->from() . ' AND a.important=1 AND r.confirmed_at IS NULL ORDER BY a.confirm_by IS NULL,a.confirm_by ASC,a.id ASC LIMIT 50', $employeeId, $today));
    }

    public function unread(int $employeeId, string $today): int
    {
        return (int) $this->db->get_var($this->db->prepare('SELECT COUNT(*) ' . $this->from() . ' AND (r.id IS NULL OR (a.important=1 AND r.confirmed_at IS NULL))', $employeeId, $today));
    }

    public function one(int $employeeId, int $id): ?object
    {
        $r = $this->db->get_row($this->db->prepare(
            "SELECT a.*,p.added_why,p.added_at,r.opened_at,r.confirmed_at FROM {$this->p} p JOIN {$this->a} a ON a.id=p.announcement_id
             LEFT JOIN {$this->r} r ON r.announcement_id=a.id AND r.employee_id=p.employee_id AND r.round=a.round WHERE p.employee_id=%d AND p.announcement_id=%d AND p.state='in'", $employeeId, $id));
        return is_object($r) ? $r : null;
    }

    public function sentList(bool $all, int $employeeId, int $userId, int $limit, int $offset): array
    {
        $w = $employeeId > 0 ? $this->db->prepare('a.author_employee_id=%d', $employeeId) : $this->db->prepare('(a.author_employee_id=0 AND a.author_user_id=%d)', $userId);
        if ($all) $w = "(a.status<>'draft' OR {$w})";
        $rows = (array) $this->db->get_results($this->db->prepare("SELECT a.* FROM {$this->a} a WHERE {$w} ORDER BY FIELD(a.status,'draft','stopped','planned') DESC,COALESCE(a.sent_at,a.send_at,a.updated_at) DESC,a.id DESC LIMIT %d OFFSET %d", $limit, $offset));
        $ids = [];
        foreach ($rows as $r) { $r->done = 0; $r->total = 0; if (in_array((string) $r->status, ['sent', 'paused', 'withdrawn'], true)) $ids[] = (int) $r->id; }
        if (!$ids) return $rows;
        $n = [];
        // Someone who left before reading it is not counted; one who read it and left later is (as ReadStats counts).
        foreach ((array) $this->db->get_results(
            "SELECT p.announcement_id id,COUNT(*) total,SUM(CASE WHEN a.important=1 THEN r.confirmed_at IS NOT NULL ELSE r.id IS NOT NULL END) done
             FROM {$this->p} p JOIN {$this->a} a ON a.id=p.announcement_id JOIN {$this->e} e ON e.id=p.employee_id
             LEFT JOIN {$this->r} r ON r.announcement_id=p.announcement_id AND r.employee_id=p.employee_id AND r.round=a.round
             WHERE p.announcement_id IN (" . implode(',', $ids) . ") AND p.state='in' AND (e.active=1 OR (CASE WHEN a.important=1 THEN r.confirmed_at IS NOT NULL ELSE r.id IS NOT NULL END)) GROUP BY p.announcement_id") as $x) $n[(int) $x->id] = $x;
        foreach ($rows as $r) if (isset($n[(int) $r->id])) { $r->done = (int) $n[(int) $r->id]->done; $r->total = (int) $n[(int) $r->id]->total; }
        return $rows;
    }

    public function readers(int $id, int $round): array
    {
        return (array) $this->db->get_results($this->db->prepare(
            "SELECT p.employee_id,p.user_id,p.state,p.notified_at,p.added_why,p.todo,p.todo_at,e.name,e.domain_name,e.active,e.profile_image_type,e.profile_image_url,e.avatar_key,d.name department,r.opened_at,r.confirmed_at
             FROM {$this->p} p JOIN {$this->e} e ON e.id=p.employee_id LEFT JOIN {$this->d} d ON d.id=p.department_id
             LEFT JOIN {$this->r} r ON r.announcement_id=p.announcement_id AND r.employee_id=p.employee_id AND r.round=%d
             WHERE p.announcement_id=%d ORDER BY e.name ASC,e.id ASC", $round, $id));
    }

    public function allReads(int $id): array
    {
        return (array) $this->db->get_results($this->db->prepare("SELECT employee_id,round,version,opened_at,confirmed_at FROM {$this->r} WHERE announcement_id=%d ORDER BY round DESC,id ASC", $id));
    }

    public function notDone(int $id, int $round, bool $important): array
    {
        $not = $important ? 'r.confirmed_at IS NULL' : 'r.id IS NULL';
        return (array) $this->db->get_results($this->db->prepare(
            "SELECT p.employee_id,p.user_id,p.notified_at,p.added_at FROM {$this->p} p JOIN {$this->e} e ON e.id=p.employee_id AND e.active=1
             LEFT JOIN {$this->r} r ON r.announcement_id=p.announcement_id AND r.employee_id=p.employee_id AND r.round=%d WHERE p.announcement_id=%d AND p.state='in' AND {$not}", $round, $id));
    }

    public function activeIds(int $id): array
    {
        return array_map('intval', (array) $this->db->get_col($this->db->prepare("SELECT p.employee_id FROM {$this->p} p JOIN {$this->e} e ON e.id=p.employee_id AND e.active=1 WHERE p.announcement_id=%d AND p.state='in'", $id)));
    }

    public function lastEmployeeId(): int
    {
        return (int) $this->db->get_var("SELECT MAX(id) FROM {$this->e}");
    }

    public function doneAmong(int $id, array $employeeIds, int $round, bool $important): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $employeeIds))));
        if (!$ids) return [];
        return array_map('intval', (array) $this->db->get_col($this->db->prepare("SELECT employee_id FROM {$this->r} WHERE announcement_id=%d AND round=%d AND employee_id IN (" . implode(',', $ids) . ')' . ($important ? ' AND confirmed_at IS NOT NULL' : ''), $id, $round)));
    }

    public function withoutAccount(int $id): array
    {
        return array_map('intval', (array) $this->db->get_col($this->db->prepare("SELECT employee_id FROM {$this->p} WHERE announcement_id=%d AND state='no_account'", $id)));
    }
}
