<?php
namespace WorkforceOne\Platform;

if (!defined('ABSPATH')) exit;

/**
 * Whether a record is the acting person's own (3.31.232, docs/tasks/own-records.md): the WordPress user on the employee's record is theirs. Nobody changes their own
 * attendance or records their own leave, except a WordPress administrator, whose own is marked in the Audit Log. Pure.
 */
final class OwnRecord
{
    public const MARK = ' (their own record)';

    public static function is(int $employeeUserId, int $actorId): bool
    {
        return $actorId > 0 && $employeeUserId === $actorId;
    }

    /** What the Audit Log adds after the name, '' when it is somebody else's. */
    public static function mark(int $employeeUserId, int $actorId): string
    {
        return self::is($employeeUserId, $actorId) ? self::MARK : '';
    }
}
