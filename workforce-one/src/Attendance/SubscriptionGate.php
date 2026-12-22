<?php
namespace WorkforceOne\Attendance;

if (!defined('ABSPATH')) exit;

/**
 * The second layer of the subscription Gate (3.31.198, docs/tasks/licensing-enforce.md §4.4): the attendance services
 * ask it before they write, so a path that skipped the Gate still stops. Without enforcement both answers are true.
 */
interface SubscriptionGate
{
    /** Sign In / Out and breaks may be recorded (false while suspended or being prepared). */
    public function attendanceOpen(): bool;

    /** Edits and new requests may be saved (true only in full mode). */
    public function changesOpen(): bool;
}
