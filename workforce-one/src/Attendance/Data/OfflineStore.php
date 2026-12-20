<?php
namespace WorkforceOne\Attendance\Data;

if (!defined('ABSPATH')) exit;

/**
 * Offline mode's two tables (docs/tasks/offline-mode.md §2): the phones registered for offline presses (one per employee, owner Q4)
 * and every Sign In / Out pressed offline with its evidence and what was decided. Made only when offline mode is first turned on;
 * before that every read is empty. Times are site-local unless named _utc.
 */
interface OfflineStore
{
    public function exists(): bool;

    public function ensureSchema(): bool;

    // ---------------------------------------------------------------- devices

    /** The user's device that is not revoked, if any. */
    public function activeDevice(int $userId): ?object;

    public function device(int $id): ?object;

    /** Registers a phone (or the same phone again) and revokes the user's others (owner Q4). Returns its id, 0 on failure. */
    public function registerDevice(int $userId, int $employeeId, string $uuid, string $publicKey, string $label, string $now): int;

    /** Revokes the user's devices (all, or all but one). Returns how many. */
    public function revokeDevices(int $userId, string $reason, string $now, int $exceptId = 0): int;

    /** The device's last contact with the server: when, in which page life (doc), and that page's performance.now(). */
    /** A contact: the anchor's server time (Unix ms) is added to the device's list, which keeps those of the last $keepMs. */
    public function touchDevice(int $id, string $now, string $doc, int $perf, int $serverMs = 0, int $keepMs = 0): void;

    /** One phone's key no longer valid (Log out on that phone). @return int rows changed */
    public function revokeDevice(int $id, string $reason, string $now): int;

    /** For the Features warning: presses waiting for their Sign In, and phones with a valid key. @return array{waiting:int,phones:int} */
    public function counts(): array;

    /** Takes a waiting press for deciding again; false when another run took it first. */
    public function claimWaiting(int $id): bool;

    /** Takes a press left "processing" since before $createdBefore (a request that died half-way); false when it is not. */
    public function reclaim(int $id, string $createdBefore, string $now): bool;

    // ---------------------------------------------------------------- presses

    /** Inserts the press as 'processing'; 0 when the same press (user, uuid) is already there. @param array<string,mixed> $row */
    public function claim(array $row): int;

    public function pressByUuid(int $userId, string $uuid): ?object;

    public function press(int $id): ?object;

    /** @param array<string,mixed> $fields */
    public function finish(int $id, array $fields): void;

    /** Presses accepted automatically for this employee with a work date in [from, to]. */
    public function autoCount(int $employeeId, string $from, string $to): int;

    /** Presses of this employee and day waiting for another (a Sign Out waiting for its Sign In). @return list<object> */
    public function waitingFor(int $employeeId, string $workDate): array;

    /** Presses that depend on this one. @return list<object> */
    public function dependents(int $pressId): array;

    /** Presses waiting since before this time. @return list<object> */
    public function expiredWaiting(string $receivedBefore, int $limit): array;

    /** Offline presses of this employee and day that went to the manager. @return list<object> */
    public function managerPresses(int $employeeId, string $workDate): array;

    /** The press rows behind these corrections. @param list<int> $correctionIds @return array<int,list<object>> */
    public function pressesForCorrections(array $correctionIds): array;

    public function pressForTimeLog(int $timeLogId): ?object;

    /** Deletes presses received before this time; returns their photo keys. @return list<string> */
    public function deleteBefore(string $receivedBefore, int $limit): array;
}
