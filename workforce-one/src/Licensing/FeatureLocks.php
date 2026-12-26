<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * Plan features (docs/tasks/licensing-enforce.md §7): a feature the verified licence sends as false is forced off.
 * True never forces a feature on, a feature the licence does not name is untouched, and the switches that only
 * exist on the site (not in HQ's catalogue) are never locked. The admin's stored choice is kept.
 */
final class FeatureLocks
{
    /** Site-only switches: not plan features. */
    public const LOCAL_ONLY = ['dark_mode', 'features_tabs', 'insights_pulse', 'ramadan', 'break_escalation_company_admin',
        // Another layout of a page (3.32.0): how a page looks is not sold by plan.
        'attendance_compact', 'attendance_hide_days', 'requests_waiting_first', 'approvals_overdue_first'];

    /**
     * @param list<string> $known the feature names this plugin has (ews_feature_<name> in Settings\Options)
     * @return list<string>
     */
    public static function forcedOff(?Licence $licence, array $known): array
    {
        if ($licence === null) return [];
        $off = [];
        foreach ($licence->features() as $name => $allowed) {
            $name = (string) $name;
            if ($allowed === false && in_array($name, $known, true) && !in_array($name, self::LOCAL_ONLY, true)) {
                $off[] = $name;
            }
        }
        return $off;
    }

    /** @param list<string> $optionNames every option name; @return list<string> the plan feature names among them */
    public static function knownFrom(array $optionNames): array
    {
        $out = [];
        foreach ($optionNames as $o) {
            if (strncmp($o, 'ews_feature_', 12) === 0) {
                $n = substr($o, 12);
                if (!in_array($n, self::LOCAL_ONLY, true)) $out[] = $n;
            }
        }
        return $out;
    }
}
