<?php
namespace WorkforceOne\Announcements\Data;

if (!defined('ABSPATH')) exit;

/** The announcements' own tables: the announcement, its texts, who it was sent to, who read it, its files (docs/tasks/announcements.md §1). */
interface AnnouncementStore
{
    public function exists(): bool;

    public function ensureSchema(): bool;

    /** One change of several rows: all or nothing. */
    public function begin(): bool;

    public function commit(): bool;

    public function rollback(): void;

    public function get(int $id): ?object;

    public function byToken(string $token): ?object;

    /** @param array<string,mixed> $row @return int its id, 0 when not saved (the token is already there) */
    public function insert(array $row): int;

    /** Only while its rev is still $rev and its status one of $statuses: the claim of every change. @param array<string,mixed> $fields @param list<string> $statuses */
    public function save(int $id, int $rev, array $fields, array $statuses): bool;

    /** @param array<string,mixed> $row */
    public function addVersion(array $row): bool;

    /** People already there are left as they are. @param list<array{employee_id:int,user_id:int,department_id:int,state:string}> $rows @return int|false rows added */
    public function addPeople(int $id, array $rows, string $why, string $todo, string $now);

    /** The active people's "to tell" for this announcement. @param list<int> $employeeIds @return int people queued */
    public function queue(int $id, string $todo, array $employeeIds, string $at): int;

    public function clearOutbox(int $id): void;

    /** Only its reminders: whoever still waits for the announcement itself keeps their place. */
    public function clearReminders(int $id): void;

    /** The people to tell now, oldest first, with their announcement's id. @return list<object> */
    public function outbox(string $now, int $limit): array;

    public function outboxLeft(string $now): bool;

    /** Takes one out of the outbox; false when another run took it, null when the database failed. */
    public function claim(int $personId, string $todo, string $now, int $round): ?bool;

    public function defer(int $personId, string $at): void;

    /** The day-before reminder of this round was queued (or was not needed). @return bool false when already marked */
    public function markAutoReminded(int $id, int $round): bool;

    public function markOpened(int $id, int $employeeId, int $userId, int $round, int $version, string $now): bool;

    /** Only while the announcement is sent and still at this round and version. */
    public function confirm(int $id, int $employeeId, int $userId, int $round, int $version, string $now): bool;

    /** "Remind them": claims the 20 hours. */
    public function claimRemind(int $id, string $before, string $now, int $by): bool;

    /** People who had no app account when it was sent and have one now. @param array<int,int> $users employee id => user id */
    public function link(int $id, array $users, string $now): int;

    /** @param array<string,mixed> $row @return int */
    public function addFile(array $row): int;

    public function file(int $id): ?object;

    /** @param list<int> $ids @return array<int,object> by id */
    public function files(array $ids): array;

    /** Announcements a file belongs to a version of (its current one or an earlier one) or none. */
    public function fileUsed(int $fileId): bool;

    public function deleteFile(int $id): void;

    /** @return list<object> */
    public function dueToSend(string $now): array;

    /** @return list<object> drafts nobody touched since $before */
    public function staleDrafts(string $before, int $limit): array;

    /** One never sent: a draft, or a planned one that was stopped. */
    public function deleteDraft(int $id): bool;

    /** @return list<object> sent ones that take new employees and are still shown */
    public function openToNew(string $today): array;

    /** @return list<object> important ones with a Confirm by of $from to $to, still shown, whose reminder has not gone */
    public function reminderCandidates(string $from, string $to, string $today): array;
}
