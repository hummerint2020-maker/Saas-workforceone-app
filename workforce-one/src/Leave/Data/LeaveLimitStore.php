<?php
namespace WorkforceOne\Leave\Data;

if (!defined('ABSPATH')) exit;

/** The table of the leave limits and closed days (3.31.226, docs/tasks/leave-limit.md). */
interface LeaveLimitStore
{
    /** Make the table. True when it is there. */
    public function ensureSchema(): bool;
    public function exists(): bool;
    /** @return list<object>|null null: the read failed (a missing table too) */
    public function rows(): ?array;
    /** The rows, locked until the end of the caller's transaction: whoever saves a leave waits here. @return list<object>|null */
    public function lockRows(): ?array;
    /** The database connection's number: another one later means the transaction and its lock were lost. '' = could not be read. */
    public function connection(): string;
    /** Whether that number is the same inside a transaction as outside it. */
    public function steady(): bool;
    /** @param array<string,mixed> $row @return int id, 0 = not saved */
    public function insert(array $row): int;
    /** Only when nobody changed it meanwhile. @param array<string,mixed> $row @return bool|null null = a database error */
    public function update(int $id, int $rev, array $row): ?bool;
    public function delete(int $id, int $rev): ?bool;
    /** Takes back a leave that was saved outside its transaction (the connection was lost). */
    public function undoLeave(int $leaveId, int $employeeId): bool;
    /** Adds the days to the balance's waiting ones, in one statement: only while this leave is there and enough days are left. @return bool|null null = a database error */
    public function reserveDays(int $leaveId, int $employeeId, int $balanceId, float $days, string $now): ?bool;
    /** Whether this waiting leave of this person is there. @return bool|null null = could not be read */
    public function leaveIsThere(int $leaveId, int $employeeId): ?bool;
}
