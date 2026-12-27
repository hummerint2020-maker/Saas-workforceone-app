<?php
namespace WorkforceOne\Reports\Data;

if (!defined('ABSPATH')) exit;

/** The saved results of the office days report (3.31.221): one row a result, one a person in it. A read that fails answers null. */
interface OfficeDaysStore
{
    /** Makes the two tables. @return bool both are there */
    public function ensureSchema(): bool;

    public function begin(): bool;

    public function commit(): bool;

    public function rollback(): void;

    /** @param array<string,mixed> $row the columns of a result @return int its id, 0 when it was not written (also: its token is taken) */
    public function insert(array $row): int;

    /** @param array<int,string> $people employee id => their row as JSON */
    public function addPeople(int $id, array $people): bool;

    public function countPeople(int $id): ?int;

    public function byToken(string $token): ?object;

    public function get(int $id): ?object;

    /** @param list<int>|null $employeeIds null = everyone in it @return array<int,string>|null employee id => JSON */
    public function people(int $id, ?array $employeeIds): ?array;

    /**
     * The results someone may see in the list, newest first.
     * @param int|null $userId null = every result; else those they saved, and the team-level ones with one of $employeeIds in them
     * @param list<int> $employeeIds
     * @return object[]|null
     */
    public function listFor(?int $userId, array $employeeIds, int $limit, int $offset): ?array;

    /** How many listFor() has in all. @param list<int> $employeeIds */
    public function countFor(?int $userId, array $employeeIds): ?int;

    /** How many this person saved. */
    public function countBy(int $userId): ?int;

    /** Removes a result with its people, all or nothing. @return bool false: it was not there, or it could not be removed and all of it is still there */
    public function delete(int $id): bool;

    /** Clears what a save that failed may have left, whatever is there: also people without their result. */
    public function discard(int $id): void;
}
