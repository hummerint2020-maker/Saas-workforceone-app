<?php
namespace WorkforceOne\Attendance;

if (!defined('ABSPATH')) exit;

/** The gate of a site that does not enforce a subscription, and of the tests: everything is open. */
final class OpenSubscription implements SubscriptionGate
{
    public function attendanceOpen(): bool { return true; }

    public function changesOpen(): bool { return true; }
}
