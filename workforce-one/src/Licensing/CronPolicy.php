<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * Which scheduled jobs run in each mode (docs/tasks/licensing-enforce.md §5). Deny by default outside full: a hook
 * not listed here does not run in limited, blocked or setup. A skipped recurring event stays scheduled and runs
 * again when the mode allows it.
 */
final class CronPolicy
{
    /** hook => the modes it runs in besides full */
    public const RUNS = [
        'ews_license_tick'             => ['limited', 'blocked', 'setup'],   // the way back
        'ews_notifications_cleanup'    => ['limited', 'blocked', 'setup'],
        'ews_privacy_cleanup'          => ['limited', 'blocked', 'setup'],
        'ews_health_rollup'            => ['limited', 'blocked', 'setup'],
        'ews_push_deliver'             => ['limited', 'blocked', 'setup'],   // delivers only what allowed actions queued
        'ews_auto_attendance_tick'     => ['limited'],
        'ews_break_duration_reminder'  => ['limited'],
        'ews_break_manager_escalation' => ['limited'],
        'ews_corrections_tick'         => ['limited'],                       // offline sign-outs, the sign-out reminder
        'ews_smart_nudges_tick'        => ['limited'],
        'ews_achievements_month_tick'  => ['limited'],                       // like the badges a Sign Out gives: attendance goes on
        'ews_whatsapp_send'            => ['limited'],
        'ews_announce_send'            => ['limited'],                       // the rest of an announcement already being sent
        'ews_announce_tick'            => [],                                // planned ones, new employees, reminders
        'ews_journey_tick'             => [],                                // reminders of steps nobody can tick while paused
        'ews_tasks_tick'               => [],
        'ews_approvals_tick'           => [],
        'ews_office_minimum_tick'      => [],
        'ews_week_lock_tick'           => [],
        'ews_ai_summary_tick'          => [],
        'ews_whatsapp_tick'            => [],
    ];

    public static function runs(string $hook, string $mode): bool
    {
        if ($mode === 'full') return true;
        return in_array($mode, self::RUNS[$hook] ?? [], true);
    }
}
