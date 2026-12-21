<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/** The plan's limits (docs/tasks/licensing-enforce.md §6). Existing rows above a limit stay; only additions are refused. */
final class Capacity
{
    public const KEYS = ['max_employees', 'max_daily_workers'];

    /** null: no limit. 0: none may be added. */
    public static function allows(int $active, int $adding, ?int $limit): bool
    {
        return $limit === null || $active + $adding <= $limit;
    }
}
