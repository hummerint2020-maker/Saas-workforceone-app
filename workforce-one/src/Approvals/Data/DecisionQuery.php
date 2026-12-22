<?php
namespace WorkforceOne\Approvals\Data;

if (!defined('ABSPATH')) exit;

/**
 * What a person decided (3.31.203, My approvals overdue first): "Your last decisions". Reads only.
 * A decision: ['type' => entity type of the approval engine (early_leave has none), 'id' => the request, 'decision' => approved | rejected |
 * accepted | declined, 'at' => when, 'by' => user, 'for' => the manager away (employee) or 0, 'approver' => the level's user or 0,
 * 'request' => its approval request or 0, 'note' => what the decider wrote].
 */
interface DecisionQuery
{
    /** The users who are, or were, a substitute of this manager. @return list<int> */
    public function substituteUsers(int $managerEmployeeId): array;

    /**
     * Levels this user decided, and levels their substitutes decided for them, newest first ($limit of each).
     * @param list<int> $substitutes
     * @return list<array<string,mixed>>
     */
    public function levels(int $userId, int $employeeId, array $substitutes, string $since, int $limit): array;

    /**
     * Decisions kept in the request's own row because no approval level took them, newest first ($limit of each kind).
     * @param list<string> $closedNotes what the system writes when it closes a correction by itself
     * @return list<array<string,mixed>>
     */
    public function direct(int $userId, int $employeeId, array $closedNotes, string $since, int $limit): array;

    /** Salary advances or schedule changes by id. @param list<int> $ids @return array<int,object> */
    public function rows(string $type, array $ids): array;
}
