<?php
namespace WorkforceOne\Attendance\Data;

if (!defined('ABSPATH')) exit;

/** The Auto Attendance page's rule list (3.31.139): a read model that joins the rules with the employees (docs/architecture/modules.json "reads"). It writes nothing. */
interface AutoRuleQuery
{
    /**
     * Every rule of an employee that still exists, with the employee's name, domain and WordPress user, switched-on ones first.
     * @param int|null $departmentId null = everyone, 0 = nobody (no department), n = that department (3.31.232)
     * @return object[]
     */
    public function listWithNames(?int $departmentId = null): array;
}
