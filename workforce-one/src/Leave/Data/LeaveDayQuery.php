<?php
namespace WorkforceOne\Leave\Data;

if (!defined('ABSPATH')) exit;

/**
 * The type of each day of approved leave (3.31.152, docs/tasks/leave-type-attendance.md): the days an approval set to
 * Vacation (ews_leave_schedule_snapshots) of the requests still Approved, with their leave type's name. Reads only.
 */
interface LeaveDayQuery
{
    /**
     * @param int[] $employeeIds
     * @return array<int,array<string,string>> employee id => Y-m-d => the type's name ('' when the type is gone or was never set)
     */
    public function typesByDay(array $employeeIds, string $from, string $to): array;

    /**
     * The days held by an approved leave (its snapshot days, Leave return 3.31.161): locked in the schedule.
     * @param int[] $employeeIds
     * @return array<int,array<string,int>> employee id => Y-m-d => the leave's id
     */
    public function heldDays(array $employeeIds, string $from, string $to): array;

    /**
     * What the schedule had before these leaves were approved (3.31.175, AI on reports: a final week's changes): leave id =>
     * Y-m-d => the status, '' for a day with no schedule. Days already given back (a cancellation, a return) are not there.
     * @param list<int> $leaveIds @return array<int,array<string,string>>
     */
    public function snapshotsOf(array $leaveIds): array;

    /**
     * The people on approved leave on a day, with its last day (3.31.205: no reminder while someone is away).
     * @param list<int> $employeeIds @return array<int,string> employee id => Y-m-d
     */
    public function approvedUntil(array $employeeIds, string $day): array;
}
