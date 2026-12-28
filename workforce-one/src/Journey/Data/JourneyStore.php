<?php
namespace WorkforceOne\Journey\Data;

if (!defined('ABSPATH')) exit;

/**
 * The employee journey's three tables (3.31.222): the lists, the people on the road, their steps. A read that fails answers null, a write false
 * or 0. Every write that must be all or nothing is one statement or is read back (wpdb connects again by itself in the middle of a transaction).
 */
interface JourneyStore
{
    /** Makes the tables. @return bool they are there */
    public function ensureSchema(): bool;

    public function begin(): bool;

    /** @return bool false also when the connection was lost since begin(): nobody knows then what was kept */
    public function commit(): bool;

    public function rollback(): void;

    /* ---- the lists */

    /** @return object[]|null id, department_id, title, owner, day_offset, rev; by department, then day */
    public function lists(string $kind): ?array;

    /** @param list<array{department_id:int,title:string,owner:string,day_offset:int}> $rows */
    public function listAdd(string $kind, array $rows): bool;

    /** @param array<string,mixed> $fields @return bool false: changed or deleted in the meantime, or not saved */
    public function listSave(int $id, int $rev, array $fields): bool;

    public function listDelete(int $id, int $rev): bool;

    /* ---- the people on the road */

    /**
     * Puts someone on the road with their steps, all or nothing.
     * @param array<string,mixed> $row @param list<array{title:string,owner:string,day_offset:int,system:string}> $steps
     * @return int its id; 0: not saved (also: this form was sent before, or the employee is on the road already)
     */
    public function create(array $row, array $steps): int;

    public function byToken(string $token): ?object;

    public function get(int $id): ?object;

    /** Someone in Employees who is on the road now. */
    public function openFor(string $kind, int $employeeId): ?object;

    /** Everyone on the road now, by first day. @return object[]|null */
    public function open(int $limit): ?array;

    /** Only whose they are: kind, employee_id, manager_employee_id and shared_at of everyone on the road now (read on every page). @return object[]|null */
    public function whose(int $limit): ?array;

    /** Those put on the road before their first day and in Employees now, whether the road is over or not: employee_id, since (the day they were put on it), first_day. @return object[]|null */
    public function early(): ?array;

    /** Those who finished or declined, the latest first. @return object[]|null */
    public function closed(int $limit): ?array;

    /** A new first day: every open step moves with it, and is told again, not to whoever did it. @param int $by their user, 0 = nobody here */
    public function setDay(int $id, int $rev, string $anchor, string $today, int $by): bool;

    /**
     * Who they are, with the steps their new department adds, all or nothing. Only of someone open who is not in Employees yet.
     * @param int $rev as it was shown: nobody changed them since
     * @param array{name:string,job_title:string,department_id:int,manager_employee_id:int} $row @param list<array{title:string,owner:string,day_offset:int}> $steps
     * @return bool|null false: changed in the meantime; null: not saved, nothing of it
     */
    public function setDetails(int $id, int $rev, array $row, array $steps, string $today, int $by): ?bool;

    /** The person is in Employees now: that step closes, and their own steps are theirs to be told. */
    public function link(int $id, int $employeeId, string $key, int $by, string $name, string $now): bool;

    /** It was not them: not in Employees after all, and that step is open again. Only someone put on the road before they were in Employees. */
    public function unlink(int $id): bool;

    /** Closes one that is open. */
    public function close(int $id, string $status, string $outcome, string $reason, int $by, string $now): bool;

    /** Closes it as done, only while every step of it is closed and the person is in Employees. */
    public function finish(int $id, string $now): bool;

    /** Back on the road. */
    public function reopen(int $id, string $today, int $by): bool;

    /** Deletes those who declined, and the leavings that were taken back, before a time, with their steps. @return int how many rows */
    public function purgeDeclined(string $before): int;

    /* ---- the leaving (3.31.224) */

    /**
     * Whoever is leaving was told: the steps that waited for it go to whose they are, never late the moment they get them, and are told again.
     * @param list<string> $owners whose steps waited (JourneyRules::HELD) @return bool false: told already, or changed in the meantime
     */
    public function share(int $id, int $rev, array $owners, string $now, int $by): bool;

    /** They are archived in Employees: that step closes. Later once more only to say who it was. @param int $by 0 = the job found it so */
    public function archived(int $id, int $by, string $name, string $now): bool;

    /**
     * The open steps of leavings that were taken back whose people have not heard of that yet, locked until the end of the transaction: told_to is kept until
     * they have, then emptied. @return object[]|null id, told_to, told_at, closed_by (a user)
     */
    public function takenBack(): ?array;

    /** The leavings of these employees they were not told of, open or not. @param list<int> $employeeIds @return object[]|null id */
    public function about(array $employeeIds): ?array;

    /* ---- the steps */

    /** @param list<int> $journeyIds @return array<int,object[]>|null by journey id */
    public function steps(array $journeyIds): ?array;

    public function step(int $id): ?object;

    /** Done, or not needed: only while it is open and the person is on the road. @param string $state done | skipped */
    public function closeStep(int $id, string $state, int $by, string $name, string $note, string $now): bool;

    /** Open again, and told again (not to whoever did it); the person is back on the road when they had finished. */
    public function openStep(int $id, string $key, int $by): bool;

    /** @param array{title:string,owner:string,day_offset:int,floor_on:string,asked_by:int} $step only while the person is on the road, and not the same step twice */
    public function addStep(int $journeyId, array $step): bool;

    /* ---- telling */

    /** Of these steps, the ones still open, locked until the end of the transaction. @param list<int> $ids @return array<int,int>|null step => its road's rev */
    public function lockOpen(array $ids): ?array;

    /** @param list<int> $ids @param string $to everyone who was told, employee ids: "3,8" @param string|null $at null = not told */
    public function told(array $ids, string $to, ?string $at): bool;

    /** @param list<int> $ids */
    public function reminded(array $ids, ?string $due, int $stage): bool;

    /** Once a day for each step. */
    public function nudge(int $id, string $today): bool;

    public function unnudge(int $id): bool;
}
