<?php
namespace WorkforceOne\Attendance;

if (!defined('ABSPATH')) exit;

/**
 * What is decided about a Sign In / Out pressed offline (3.31.183, docs/tasks/offline-mode.md §5, owner §13): its time, whether that
 * time is proven, whether the location and face are sound, and whether it is accepted automatically, sent to the manager or refused.
 *
 * Pure: no WordPress calls. Times are Unix milliseconds unless named otherwise.
 */
final class OfflinePressRules
{
    /** The phone clock and the elapsed time may differ by this much (or 1% of the elapsed time) before the time is not proven. */
    public const DRIFT_MS = 90000;
    /** The phone clock's offset from the server may change by this much between the anchor and the upload. */
    public const SKEW_MS = 120000;
    /** The GPS fix may be this much older than the press. */
    public const FIX_AGE_MS = 120000;
    /** A server contact this close before the upload is the upload's own (not "online after the press"). */
    public const RECENT_MS = 300000;
    /** Presses a phone keeps. */
    public const QUEUE = 20;

    public const AUTO = 'auto';
    public const MANAGER = 'manager';
    public const REFUSED = 'refused';
    public const DUPLICATE = 'duplicate';
    public const WAITING = 'waiting';

    /**
     * The press time and whether it is proven.
     * $p: anchor_server_ms, anchor_phone_ms, anchor_doc, press_doc, mono_ms, wall_ms, phone_press_ms, phone_upload_ms.
     * $contacts: the device's server contacts (Unix ms; an int = only the last one, 0: none). $type: sign_in | sign_out.
     * @param array<string,mixed> $p @param int|list<int> $contacts @return array{ms:int,sure:bool,reasons:list<string>,delay_ms:int}
     */
    public static function time(array $p, int $receivedMs, int $maxDelayS, $contacts, string $type, int $contactWindowS): array
    {
        $contacts = array_values(array_filter(array_map('intval', is_array($contacts) ? $contacts : [$contacts])));
        $anchor = (int) ($p['anchor_server_ms'] ?? 0);
        $mono = (int) ($p['mono_ms'] ?? 0);
        $wall = (int) ($p['wall_ms'] ?? 0);
        $skewAnchor = (int) ($p['anchor_phone_ms'] ?? 0) - $anchor;
        $skewUpload = (int) ($p['phone_upload_ms'] ?? 0) - $receivedMs;
        $clockOk = abs($skewUpload - $skewAnchor) <= self::SKEW_MS;
        $sameDoc = (string) ($p['press_doc'] ?? '') !== '' && hash_equals((string) ($p['anchor_doc'] ?? ''), (string) ($p['press_doc'] ?? ''));
        $reasons = [];
        if ($sameDoc && $mono >= 0) {
            $tMono = $anchor + $mono;
            $tWall = $anchor + $wall;
            $driftOk = abs($wall - $mono) <= max(self::DRIFT_MS, (int) floor($mono / 100));
            if (!$driftOk) $reasons[] = 'clock_changed';
            if (!$clockOk) $reasons[] = 'clock_changed';
            // The less favourable of the two clocks: a later Sign In, an earlier Sign Out.
            $ms = $driftOk && $clockOk ? ($type === 'sign_out' ? min($tMono, $tWall) : max($tMono, $tWall)) : $tMono;
        } else {
            // A restart or reload offline: the phone clock, corrected by its offset at the anchor. It can be moved back before the
            // app is opened again, so such a press always goes to the manager (owner, 3.31.183 review; replaces Q8's automatic case).
            $ms = (int) ($p['phone_press_ms'] ?? 0) - $skewAnchor;
            $reasons[] = 'restarted';
        }
        if ($ms < $anchor || $ms > $receivedMs) { $reasons[] = 'time_unproven'; $ms = max($anchor, min($ms, $receivedMs)); }
        if ($receivedMs - $ms > $maxDelayS * 1000) $reasons[] = 'late';
        // Owner Q2: within 2 hours of the device's last server contact.
        $before = $anchor;   // the last contact before the press
        foreach ($contacts as $c) {
            if ($c <= $ms && $c > $before) $before = $c;
        }
        if ($ms - $before > $contactWindowS * 1000) $reasons[] = 'stale_contact';
        // The device talked to the server after the press, apart from just before this upload: it was not offline. Every contact
        // counts, not only the last one (review 3.31.183: the upload's own contact always hid the earlier ones).
        foreach ($contacts as $c) {
            if ($c > $ms && $c < $receivedMs - self::RECENT_MS) {
                $reasons[] = 'was_online';
                break;
            }
        }
        $reasons = array_values(array_unique($reasons));
        $sure = !array_intersect($reasons, ['clock_changed', 'restarted', 'time_unproven', 'was_online']);
        return ['ms' => $ms, 'sure' => $sure, 'reasons' => $reasons, 'delay_ms' => max(0, $receivedMs - $ms)];
    }

    /**
     * Whether the location supports an automatic acceptance (owner Q5: Sign In inside the place when the day needs a location; Sign Out
     * as online). $integrity: LocationAssessment::integrity()'s status. @return array{0:bool,1:string} ok, reason
     */
    public static function locationSound(string $type, bool $needsLocation, bool $enforced, ?float $lat, ?float $lng, ?float $accuracy,
        ?int $fixMs, int $pressMs, string $integrity, string $status): array
    {
        if (!$needsLocation) return [true, ''];
        if ($lat === null || $lng === null) return [false, 'no_location'];
        // Owner Q5: a Sign Out as online, where any position is accepted.
        if ($type === 'sign_out') return [true, ''];
        if ($accuracy === null || $accuracy > LocationAssessment::MAX_ACCURACY_METERS) return [false, 'accuracy'];
        if ($fixMs === null || abs($pressMs - $fixMs) > self::FIX_AGE_MS) return [false, 'fix_age'];
        if ($integrity !== '' && $integrity !== 'verified') return [false, 'integrity'];
        if ($type === 'sign_in' && $enforced && $status !== 'inside') return [false, 'outside'];
        return [true, ''];
    }

    /**
     * The decision. $f: rule (SignInRules failure code or ''), time_sure (bool), time_reasons, location_ok, location_reason, face
     * (not_required | matched | failed | replay | missing), auto_count, cap, month_closed, pending_correction.
     * @param array<string,mixed> $f @return array{decision:string,reason:string}
     */
    public static function decide(array $f): array
    {
        $rule = (string) ($f['rule'] ?? '');
        $sure = !empty($f['time_sure']);
        // The same rules and words as online; too early / too late only when the time is proven (otherwise the manager decides).
        if (in_array($rule, [SignInRules::NO_EMPLOYEE, SignInRules::GENERAL_LEAVE, SignInRules::NOT_WORKING_DAY], true)) return ['decision' => self::REFUSED, 'reason' => $rule];
        if ($rule === 'attendance_disabled') return ['decision' => self::REFUSED, 'reason' => $rule];
        if ($sure && in_array($rule, [SignInRules::TOO_EARLY, SignInRules::TOO_LATE], true)) return ['decision' => self::REFUSED, 'reason' => $rule];
        if ($rule === SignInRules::NOT_SIGNED_IN) return ['decision' => self::WAITING, 'reason' => $rule];
        if ($rule !== '' && !in_array($rule, [SignInRules::TOO_EARLY, SignInRules::TOO_LATE, SignInRules::FACE_REQUIRED], true)) return ['decision' => self::MANAGER, 'reason' => $rule];
        $reasons = array_values((array) ($f['time_reasons'] ?? []));
        if ($reasons) return ['decision' => self::MANAGER, 'reason' => (string) $reasons[0]];
        if ($rule !== '') return ['decision' => self::MANAGER, 'reason' => $rule];
        if (empty($f['location_ok'])) return ['decision' => self::MANAGER, 'reason' => (string) ($f['location_reason'] ?: 'location')];
        $face = (string) ($f['face'] ?? 'not_required');
        if (!in_array($face, ['not_required', 'matched'], true)) return ['decision' => self::MANAGER, 'reason' => 'face_' . $face];
        if (!empty($f['month_closed'])) return ['decision' => self::MANAGER, 'reason' => 'month_closed'];
        if (!empty($f['pending_correction'])) return ['decision' => self::MANAGER, 'reason' => 'pending_correction'];
        if ((int) ($f['auto_count'] ?? 0) >= (int) ($f['cap'] ?? 0)) return ['decision' => self::MANAGER, 'reason' => 'cap'];
        return ['decision' => self::AUTO, 'reason' => ''];
    }

    /** The checks shown to the manager: [key, ok]. @param array<string,mixed> $f @return list<array{0:string,1:bool}> */
    public static function checks(array $f): array
    {
        $r = (array) ($f['time_reasons'] ?? []);
        return [
            ['time', !array_intersect($r, ['clock_changed', 'restarted', 'time_unproven', 'was_online'])],
            ['location', !empty($f['location_ok'])],
            ['face', in_array((string) ($f['face'] ?? 'not_required'), ['not_required', 'matched'], true)],
            ['delay', !in_array('late', $r, true)],
            ['contact', !in_array('stale_contact', $r, true)],
        ];
    }

    /** "2026-12-10" → the first and last day of its month. @return array{0:string,1:string} */
    public static function month(string $day): array
    {
        $first = substr($day, 0, 7) . '-01';
        return [$first, gmdate('Y-m-t', (int) strtotime($first))];
    }
}
