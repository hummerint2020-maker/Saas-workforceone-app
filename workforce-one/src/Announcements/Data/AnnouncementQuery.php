<?php
namespace WorkforceOne\Announcements\Data;

if (!defined('ABSPATH')) exit;

/** The announcements' reads for the pages (docs/tasks/announcements.md §3). */
interface AnnouncementQuery
{
    /**
     * What a person was sent and may still open, newest first, without the ones waiting for their confirmation.
     * @param string $filter '' | unread | important @return list<object>
     */
    public function mine(int $employeeId, string $filter, string $today, int $limit, int $offset): array;

    /** Important ones this person has not confirmed, the nearest Confirm by first. @return list<object> */
    public function waitingFor(int $employeeId, string $today): array;

    public function unread(int $employeeId, string $today): int;

    /** One as this person has it (their read of the current text), or null when it was not sent to them. */
    public function one(int $employeeId, int $id): ?object;

    /** $all: everyone's, without others' drafts; else what this employee (or, without a record, this account) wrote. @return list<object> with done and total */
    public function sentList(bool $all, int $employeeId, int $userId, int $limit, int $offset): array;

    /** Everyone it was sent to, with their read of the current text. @return list<object> */
    public function readers(int $id, int $round): array;

    /** Every read of every round, for the export. @return list<object> */
    public function allReads(int $id): array;

    /** People who have not done what it asks, still active, with an account: for a reminder. @return list<object> employee_id, user_id */
    public function notDone(int $id, int $round, bool $important): array;

    /** The active people it was sent to. @return list<int> */
    public function activeIds(int $id): array;

    /** The newest employee's id. */
    public function lastEmployeeId(): int;

    /** Of these people, who has already read (an important one: confirmed) this round. @param int[] $employeeIds @return list<int> */
    public function doneAmong(int $id, array $employeeIds, int $round, bool $important): array;

    /** Ids of the people without an app account that this one waits for. @return list<int> */
    public function withoutAccount(int $id): array;
}
