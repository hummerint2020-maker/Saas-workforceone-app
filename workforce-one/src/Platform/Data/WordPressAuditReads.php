<?php
namespace WorkforceOne\Platform\Data;

if (!defined('ABSPATH')) exit;

use WorkforceOne\Platform\AuditReads;

/** SQL adapter of AuditReads (3.31.175): the Audit Log table, read only. */
final class WordPressAuditReads implements AuditReads
{
    /** @var \wpdb */
    private $db;
    /** @var string */
    private $t;

    public function __construct(\wpdb $db, string $auditTable)
    {
        $this->db = $db;
        $this->t = $auditTable !== '' ? $auditTable : $db->prefix . 'ews_audit_log';
    }

    public function byActionPrefix(string $prefix, string $since, array $except, array $employeeIds, int $limit, int $beforeId = 0): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $employeeIds))));
        if (!$ids) return [];
        $where = $this->db->prepare("action LIKE %s AND created_at>=%s AND entity='employee'", $this->db->esc_like($prefix) . '%', $since);
        foreach ($except as $a) $where .= $this->db->prepare(' AND action<>%s', (string) $a);
        if ($beforeId > 0) $where .= $this->db->prepare(' AND id<%d', $beforeId);
        $where .= ' AND entity_id IN (' . implode(',', $ids) . ')';
        $rows = array_values((array) $this->db->get_results("SELECT id,user_id,action,entity_id,details,created_at FROM {$this->t} WHERE {$where} ORDER BY id DESC" . $this->db->prepare(' LIMIT %d', max(1, $limit))));
        return array_reverse($rows);
    }

    public function byEntity(string $entity, int $entityId, int $limit): array
    {
        return array_values((array) $this->db->get_results($this->db->prepare("SELECT id,user_id,action,details,created_at FROM {$this->t} WHERE entity=%s AND entity_id=%d ORDER BY id DESC LIMIT %d", $entity, $entityId, max(1, $limit))));
    }
}
