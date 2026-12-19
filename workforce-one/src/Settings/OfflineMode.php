<?php
namespace WorkforceOne\Settings;

if (!defined('ABSPATH')) exit;

/**
 * Offline mode of the installed app (docs/tasks/offline-mode.md, owner 2026-12-10): read saved pages offline, and Sign In / Out
 * offline sent when back online. One switch, off by default; needs the Offline screen and Attendance Corrections (owner Q1).
 *
 * Pure: no WordPress calls.
 */
final class OfflineMode
{
    public const DEFAULTS = ['enabled' => 0, 'max_delay_hours' => 12, 'monthly_cap' => 8];
    /** [min, max] of each number. */
    public const BOUNDS = ['max_delay_hours' => [1, 72], 'monthly_cap' => [0, 31]];
    /** The app views kept on the phone (owner Q9): never pay, advances, approvals or admin pages. */
    public const PAGES = ['dashboard', 'time', 'schedule', 'requests', 'vacation', 'profile', 'notifications'];
    /** Automatic acceptance needs the press within this many seconds of the device's last server contact (owner Q2). */
    public const LAST_CONTACT_SECONDS = 7200;
    /** Saved page copies older than this are not shown (owner Q7). */
    public const COPY_DAYS = 14;

    /** @param mixed $saved @return array{enabled:int,max_delay_hours:int,monthly_cap:int} */
    public static function config($saved): array
    {
        $s = self::DEFAULTS;
        if (!is_array($saved)) return $s;
        $s['enabled'] = !empty($saved['enabled']) ? 1 : 0;
        foreach (self::BOUNDS as $k => [$min, $max]) {
            if (isset($saved[$k]) && is_numeric($saved[$k]) && (int) $saved[$k] >= $min && (int) $saved[$k] <= $max) $s[$k] = (int) $saved[$k];
        }
        return $s;
    }

    /**
     * The form's values, or the error code 'offline_mode_numbers'.
     * @param array<string,mixed> $post @param array<string,mixed> $was @return array{enabled:int,max_delay_hours:int,monthly_cap:int}|string
     */
    public static function fromPost(array $post, array $was)
    {
        $out = ['enabled' => !empty($post['offline_mode_enabled']) ? 1 : 0];
        foreach (['max_delay_hours' => 'offline_mode_delay', 'monthly_cap' => 'offline_mode_cap'] as $k => $field) {
            $raw = trim((string) ($post[$field] ?? ''));
            if ($raw === '') { $out[$k] = (int) ($was[$k] ?? self::DEFAULTS[$k]); continue; }
            [$min, $max] = self::BOUNDS[$k];
            if (!preg_match('/^\d+$/', $raw) || (int) $raw < $min || (int) $raw > $max) return 'offline_mode_numbers';
            $out[$k] = (int) $raw;
        }
        return $out;
    }

    /** @param array<string,mixed> $c */
    public static function summary(array $c): string
    {
        $c = self::config($c);
        return ($c['enabled'] ? 'on' : 'off') . '; max delay ' . $c['max_delay_hours'] . ' h; ' . $c['monthly_cap'] . ' automatic a month';
    }
}
