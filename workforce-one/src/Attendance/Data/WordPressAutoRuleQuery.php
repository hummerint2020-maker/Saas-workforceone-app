<?php
namespace WorkforceOne\Attendance\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for the Auto Attendance rule list (3.31.139). */
final class WordPressAutoRuleQuery implements AutoRuleQuery
{
    /** @var \wpdb */
    private $db;
    /** @var string */
    private $emps;
    /** @var string */
    private $rules;

    public function __construct(\wpdb $db, string $employeesTable)
    {
        $this->db = $db;
        $this->emps = $employeesTable;
        $this->rules = $db->prefix . 'ews_auto_attendance_rules';
    }

    public function listWithNames(?int $departmentId = null): array
    {
        if ($departmentId !== null && $departmentId <= 0) return [];
        $where = $departmentId === null ? '' : $this->db->prepare(' WHERE e.department_id=%d', $departmentId);
        return (array) $this->db->get_results("SELECT r.*,e.name,e.domain_name,e.wp_user_id FROM {$this->rules} r INNER JOIN {$this->emps} e ON e.id=r.employee_id{$where} ORDER BY r.enabled DESC,r.id DESC");
    }
}
