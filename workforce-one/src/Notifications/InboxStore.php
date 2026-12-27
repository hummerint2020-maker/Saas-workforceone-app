<?php
namespace WorkforceOne\Notifications;

if (!defined('ABSPATH')) exit;

/** Persistence owned by Notifications. Callers provide the recipient, never an unscoped inbox. */
interface InboxStore
{
    /** @param array<string,mixed> $row @return int saved id, or 0 on failure */
    public function insert(array $row): int;
    public function setLink(int $id, string $link): void;
    public function unreadCount(int $userId): int;
    /** @return object[] */
    public function rows(int $userId, int $limit, bool $unreadOnly): array;
    /** A person's notifications created at or after a local time, newest first (read or not). @return object[] */
    public function since(int $userId, string $since, int $limit): array;
    public function findForUser(int $id, int $userId): ?object;
    public function markRead(int $id, int $userId, string $at, bool $unreadOnly): bool;
    /** A person's unread ones about one thing (an announcement they just opened). @return int how many */
    public function markReadAbout(int $userId, string $entity, int $entityId, string $at): int;
    /** Everyone's notifications about one thing. @return list<int> */
    public function idsAbout(string $entity, int $entityId): array;
    public function markAllRead(int $userId, string $at): void;
    public function deleteBefore(string $cutoff): void;
    /** Notifications that were not to be sent after all (a save that failed midway, 3.31.222). @param list<int> $ids */
    public function deleteIds(array $ids): void;
}
