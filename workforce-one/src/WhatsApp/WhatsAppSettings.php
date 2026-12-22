<?php
namespace WorkforceOne\WhatsApp;

if (!defined('ABSPATH')) exit;

/**
 * The WhatsApp settings (Feature Configuration), with the owner's defaults (2026-12-05: N3, N5, N6, Q12, Q14, Q15).
 *
 * Pure: no WordPress calls.
 */
final class WhatsAppSettings
{
    public const DEFAULTS = [
        'person_daily' => 8, 'person_hourly' => 4, 'site_daily' => 200, 'site_per_minute' => 4, 'warmup_days' => 14, 'warmup_daily' => 50,
        'quiet_from' => '22:00', 'quiet_until' => '07:00', 'include_link' => 1, 'notify_ttl_hours' => 12, 'reconfirm_days' => 180,
        'retention_days' => 30, 'catchup_hours' => 24, 'alert_failed_daily' => 5,
    ];
    /** [min, max] of each number. */
    public const BOUNDS = [
        'person_daily' => [1, 50], 'person_hourly' => [1, 20], 'site_daily' => [1, 2000], 'site_per_minute' => [1, 20], 'warmup_days' => [0, 60],
        'warmup_daily' => [1, 500], 'notify_ttl_hours' => [1, 72], 'alert_failed_daily' => [0, 500],
    ];
    /** The notification kinds that go to WhatsApp unless the administrator changes them (owner Q5). */
    public const ON_BY_DEFAULT = ['leave', 'vacation', 'correction', 'swap', 'schedule', 'system', 'signout_reminder', 'smart_nudge', 'announcement'];   // announcement (3.31.205): the important ones only
    /**
     * Kinds added to the defaults after a site may have saved its WhatsApp column (owner, 2026-12-06: the Sign In / Out reminders,
     * for the employee to choose on My Profile). A column saved before them gets them on once; a column saved since keeps its choice.
     */
    public const ADDED_LATER = ['signout_reminder' => 'reminders', 'smart_nudge' => 'reminders'];
    /** The kinds whose message goes as it is, not as a neutral line (owner, 2026-12-05: the schedule change itself; nothing private). */
    public const FULL_TEXT = ['schedule', 'signout_reminder', 'smart_nudge'];
    /**
     * Reminders that matter only now (owner, 2026-12-06): never held by quiet hours, never put in a summary, never moved to
     * tomorrow. The Sign In reminder goes within the hour or not at all; the Sign Out reminder the same day or not at all.
     */
    public const TIMELY = ['smart_nudge' => 'hour', 'signout_reminder' => 'day'];

    /** When a message of this kind stops being worth sending (UTC timestamp). $endOfDay: the next local midnight. */
    public static function expiry(string $category, int $now, int $endOfDay, int $ttlHours): int
    {
        $ttl = $now + max(1, $ttlHours) * 3600;
        $timely = self::TIMELY[$category] ?? '';
        if ($timely === 'hour') return min($ttl, $now + 3600);
        if ($timely === 'day') return max($now + 60, min($ttl, $endOfDay));
        return $ttl;
    }

    public static function timely(string $category): bool
    {
        return isset(self::TIMELY[$category]);
    }

    /** @param mixed $saved @return array<string,mixed> */
    public static function get($saved): array
    {
        $s = self::DEFAULTS;
        if (!is_array($saved)) return $s;
        foreach (self::BOUNDS as $k => [$min, $max]) if (isset($saved[$k]) && (int) $saved[$k] >= $min && (int) $saved[$k] <= $max) $s[$k] = (int) $saved[$k];
        foreach (['quiet_from', 'quiet_until'] as $k) if (isset($saved[$k]) && Pacing::minutes((string) $saved[$k]) >= 0) $s[$k] = (string) $saved[$k];
        if (isset($saved['include_link'])) $s['include_link'] = $saved['include_link'] ? 1 : 0;
        return $s;
    }

    /**
     * The form's values, or the error code.
     * @param array<string,mixed> $post @return array{0:array<string,mixed>|null,1:string}
     */
    public static function fromPost(array $post): array
    {
        $s = self::DEFAULTS;
        foreach (self::BOUNDS as $k => [$min, $max]) {
            if (!isset($post['wa_' . $k])) continue;
            $v = trim((string) $post['wa_' . $k]);
            if (!preg_match('/^\d{1,5}$/', $v) || (int) $v < $min || (int) $v > $max) return [null, 'wa_limits'];
            $s[$k] = (int) $v;
        }
        if ($s['person_hourly'] > $s['person_daily'] || $s['warmup_daily'] > $s['site_daily']) return [null, 'wa_limits'];
        foreach (['quiet_from', 'quiet_until'] as $k) {
            if (!isset($post['wa_' . $k])) continue;
            $v = trim((string) $post['wa_' . $k]);
            if ($v !== '' && Pacing::minutes($v) < 0) return [null, 'wa_quiet'];
            $s[$k] = $v === '' ? '00:00' : $v;
        }
        $s['include_link'] = !empty($post['wa_include_link']) ? 1 : 0;
        return [$s, ''];
    }

    /** What is stored: only the values that differ from the defaults. @param array<string,mixed> $s @return array<string,mixed> */
    public static function stored(array $s): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $v) if (isset($s[$k]) && $s[$k] !== $v) $out[$k] = $s[$k];
        return $out;
    }

    /**
     * The administrator's WhatsApp column (Notification Settings): kind => on. Kinds never set take the defaults.
     * @param mixed $saved @param list<string> $kinds @return array<string,int>
     */
    public static function policy($saved, array $kinds): array
    {
        $out = [];
        foreach ($kinds as $k) {
            $mark = self::ADDED_LATER[$k] ?? '';
            $chosen = is_array($saved) && array_key_exists($k, $saved) && ($mark === '' || !empty($saved['_' . $mark]));
            $out[$k] = $chosen ? ($saved[$k] ? 1 : 0) : (in_array($k, self::ON_BY_DEFAULT, true) ? 1 : 0);
        }
        return $out;
    }

    /** @param mixed $posted kind => 1 @param list<string> $kinds @return array<string,int> */
    public static function policyFromPost($posted, array $kinds): array
    {
        $out = [];
        foreach ($kinds as $k) $out[$k] = is_array($posted) && !empty($posted[$k]) ? 1 : 0;
        foreach (array_unique(self::ADDED_LATER) as $mark) $out['_' . $mark] = 1;   // the administrator has seen these kinds
        return $out;
    }
}
