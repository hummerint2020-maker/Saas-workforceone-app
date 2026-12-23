<?php
namespace WorkforceOne\Announcements;

if (!defined('ABSPATH')) exit;

/**
 * Company announcements (3.31.205, docs/tasks/announcements.md): what a form may hold, the state of one, who may do what with it,
 * and when a reminder is due. Dates and times are the site's local ones ("Y-m-d", "Y-m-d H:i:s").
 *
 * Pure: no WordPress calls.
 */
final class AnnouncementRules
{
    /** The states of one that was sent: who read it is known. */
    public const SENT = ['live', 'paused', 'ended', 'withdrawn'];
    public const TITLE_MAX = 150;
    public const BODY_MAX = 5000;
    /** "Remind them" once in this many hours. */
    public const REMIND_HOURS = 20;
    /** A planned one not sent within this many hours of its time is not sent any more (the site was asleep, the feature off). */
    public const LATE_HOURS = 24;
    /** The day-before reminder, and one held back by a leave, go from this time on. */
    public const REMIND_AT = '09:00';
    /** A draft nobody touched for this many days is deleted with its files. */
    public const DRAFT_DAYS = 7;

    public static function date(string $v): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
        return $v;
    }

    /** "2026-12-24T09:00" (or with a space, with seconds) => "2026-12-24 09:00:00". */
    public static function moment(string $v): ?string
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})[T ]([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $v, $m) || self::date($m[1]) === null) return null;
        return $m[1] . ' ' . $m[2] . ':' . $m[3] . ':00';
    }

    /**
     * The writing form (unslashed). $level: all | team; $now: the site's time.
     * @param array<string,mixed> $post
     * @return array{0:array<string,mixed>,1:string} the fields, and the error: '' | title | body | long | audience | date | send_past |
     *   confirm_before_send | until_before_confirm | new_needs_until
     */
    public static function fromPost(array $post, string $level, string $now): array
    {
        $important = !empty($post['important']);
        $f = [
            'title' => self::line((string) ($post['title'] ?? '')), 'body' => self::text((string) ($post['body'] ?? '')),
            'scope' => $level === 'all' ? 'all' : 'team', 'audience' => Audience::clean($post),
            'important' => $important ? 1 : 0, 'confirm_by' => null, 'show_until' => null, 'send_at' => null, 'new_too' => !empty($post['new_too']) ? 1 : 0,
        ];
        $bad = '';
        if ($important && trim((string) ($post['confirm_by'] ?? '')) !== '') { $f['confirm_by'] = self::date(trim((string) $post['confirm_by'])); if ($f['confirm_by'] === null) $bad = 'date'; }
        if (trim((string) ($post['show_until'] ?? '')) !== '') { $f['show_until'] = self::date(trim((string) $post['show_until'])); if ($f['show_until'] === null) $bad = 'date'; }
        if ((string) ($post['send_when'] ?? '') === 'later') { $f['send_at'] = self::moment(trim((string) ($post['send_at'] ?? ''))); if ($f['send_at'] === null) $bad = 'date'; }
        if (self::blank($f['title'])) return [$f, 'title'];
        if (self::blank($f['body'])) return [$f, 'body'];
        if (self::len($f['title']) > self::TITLE_MAX || self::len($f['body']) > self::BODY_MAX) return [$f, 'long'];
        if ($bad !== '') return [$f, $bad];
        if (!Audience::chosen($f['audience'])) return [$f, 'audience'];
        if ($f['send_at'] !== null && $f['send_at'] <= $now) return [$f, 'send_past'];
        return [$f, self::datesError($f, $f['send_at'] ?? $now)];
    }

    /**
     * Changing a sent one: title, text, Confirm by, Show until. $again: everyone is asked to confirm the new text.
     * @param array<string,mixed> $post @param object $a the announcement
     * @return array{0:array<string,mixed>,1:string}
     */
    public static function editFromPost(array $post, object $a, bool $again, string $now): array
    {
        [$f, $e] = self::fromPost(['title' => $post['title'] ?? '', 'body' => $post['body'] ?? '', 'important' => (int) $a->important, 'confirm_by' => $post['confirm_by'] ?? '',
            'show_until' => $post['show_until'] ?? '', 'new_too' => (int) $a->new_too, 'mode' => 'everyone'], (string) $a->scope, $now);
        $out = ['title' => $f['title'], 'body' => $f['body'], 'confirm_by' => $f['confirm_by'], 'show_until' => $f['show_until']];
        // A date already gone stays allowed when nothing asks people again; asking again needs one that is still ahead (or none).
        if ($e === 'confirm_before_send' && !$again && $out['confirm_by'] === $a->confirm_by) $e = self::datesError(['confirm_by' => null] + $f, $now);   // the other dates still count
        // A paused one keeps a last day that passed meanwhile: a later one is needed to show it again, not to correct its text.
        if ($e === 'until_before_confirm' && (string) ($a->status ?? '') === 'paused' && $out['show_until'] === $a->show_until && (string) $out['confirm_by'] <= (string) $out['show_until']) $e = '';
        return [$out, $e];
    }

    /**
     * Only its times, by whoever manages anyone's: when it is sent (one not sent yet), Confirm by (an important one), Show until. Nothing else is read.
     * @param array<string,mixed> $post @param object $a the announcement
     * @return array{0:array<string,string|null>,1:string} confirm_by, show_until and, for a planned one, send_at; the error as in fromPost()
     */
    public static function timesFromPost(array $post, object $a, string $now): array
    {
        $planned = (string) $a->status === 'planned';
        $f = ['confirm_by' => null, 'show_until' => null];
        $bad = '';
        foreach ((int) $a->important ? ['confirm_by', 'show_until'] : ['show_until'] as $k) {
            $v = trim((string) ($post[$k] ?? ''));
            if ($v !== '' && ($f[$k] = self::date($v)) === null) $bad = 'date';
        }
        if ($planned && ($f['send_at'] = self::moment(trim((string) ($post['send_at'] ?? '')))) === null) $bad = 'date';
        if ($bad !== '') return [$f, $bad];
        // The minute it was planned for may have just come: that alone does not refuse the other dates.
        if ($planned && $f['send_at'] <= $now && $f['send_at'] !== self::moment((string) $a->send_at)) return [$f, 'send_past'];
        $check = $f + ['new_too' => (int) $a->new_too];
        $e = self::datesError($check, $planned ? (string) $f['send_at'] : $now);
        // A date already gone stays allowed while it is not the one being changed.
        if ($e === 'confirm_before_send' && !$planned && $f['confirm_by'] === ($a->confirm_by ?: null)) $e = self::datesError(['confirm_by' => null] + $check, $now);
        return [$f, $e];
    }

    /** Whether the dates still make sense for one sent at $send ('' = yes). @param array<string,mixed> $f confirm_by, show_until, new_too */
    public static function datesError(array $f, string $send): string
    {
        $day = substr($send, 0, 10);
        if ($f['confirm_by'] !== null && $f['confirm_by'] < $day) return 'confirm_before_send';
        if ($f['show_until'] !== null && $f['show_until'] < max($day, (string) $f['confirm_by'])) return 'until_before_confirm';
        if ($f['new_too'] && $f['show_until'] === null) return 'new_needs_until';
        return '';
    }

    /** draft | planned | stopped | live | paused | ended | withdrawn */
    public static function state(object $a, string $today): string
    {
        $s = (string) $a->status;
        if ($s !== 'sent') return $s;
        return !empty($a->show_until) && (string) $a->show_until < $today ? 'ended' : 'live';
    }

    /**
     * What someone may do with one. $level: all | team | '' (no permission: a reader), $own: they wrote it.
     * see (its page and who read it) | edit | withdraw | plan (change, send or stop one not sent) | remind | export
     * $manage: they may also change the times of, pause, show again or cancel anyone's: times | pause | resume
     */
    public static function may(string $action, string $level, bool $own, string $state, bool $manage = false): bool
    {
        if ($manage) switch ($action) {
            case 'see': if ($state !== 'draft') return true; break;   // a draft is its writer's alone
            case 'withdraw': if (in_array($state, ['planned', 'live', 'paused'], true)) return true; break;
            case 'times': return in_array($state, ['planned', 'live', 'paused', 'ended'], true);
            case 'pause': return $state === 'live';
            case 'resume': return $state === 'paused';
        }
        if ($level !== 'all' && $level !== 'team') return false;
        if (!$own && $level !== 'all') return false;
        $sent = in_array($state, self::SENT, true);
        switch ($action) {
            case 'see': return $own || $sent || $state === 'planned' || $state === 'stopped';   // a draft is its writer's alone
            case 'export': return $sent;
            case 'edit': return $own && ($state === 'live' || $state === 'paused');
            case 'withdraw': return $state === 'live' || $state === 'planned' || $state === 'paused';
            case 'plan': return $own && in_array($state, ['draft', 'planned', 'stopped'], true);
            case 'remind': return $state === 'live';
        }
        return false;
    }

    /** The day before Confirm by, from REMIND_AT on, once for each round. '' = no reminder at all (no date, or sent too late for one). */
    public static function reminderAt(?string $confirmBy, string $roundAt): string
    {
        if (!$confirmBy) return '';
        $day = self::addDays($confirmBy, -1);
        return $day > substr($roundAt, 0, 10) ? $day . ' ' . self::REMIND_AT . ':00' : '';
    }

    public static function reminderDue(object $a, string $now): bool
    {
        if ((string) $a->status !== 'sent' || !(int) $a->important || self::state($a, substr($now, 0, 10)) !== 'live') return false;
        $at = self::reminderAt($a->confirm_by ?: null, (string) $a->round_at);
        return $at !== '' && $now >= $at && substr($now, 0, 10) <= (string) $a->confirm_by;
    }

    /** $roundAt: when it was sent, or asked again. Not within an hour of it: a press by mistake right after sending would tell everyone twice. */
    public static function canRemind(?string $last, string $now, string $roundAt = ''): bool
    {
        if ($roundAt !== '' && self::seconds($now) - self::seconds($roundAt) < 3600) return false;
        return !$last || self::seconds($now) - self::seconds($last) >= self::REMIND_HOURS * 3600;
    }

    public static function plannedLate(string $sendAt, string $now): bool
    {
        return self::seconds($now) - self::seconds($sendAt) > self::LATE_HOURS * 3600;
    }

    /** The first words of the text, for a list and a notification. */
    public static function excerpt(string $body, int $max = 140): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $body));
        if (self::len($t) <= $max) return $t;
        $cut = mb_substr($t, 0, $max);
        $sp = mb_strrpos($cut, ' ');
        return rtrim($sp !== false && $sp > $max * 0.6 ? mb_substr($cut, 0, $sp) : $cut, " .,،;:") . '…';
    }

    public static function addDays(string $date, int $n): string
    {
        return gmdate('Y-m-d', (int) strtotime($date . ' 12:00:00 UTC') + $n * 86400);
    }

    private static function seconds(string $local): int { return (int) strtotime($local . ' UTC'); }

    private static function len(string $s): int { return mb_strlen($s); }

    /** Only spaces, or characters nobody sees. */
    private static function blank(string $s): bool { return preg_match('/[^\p{Z}\p{C}]/u', $s) !== 1; }

    private static function line(string $s): string
    {
        return trim((string) preg_replace('/[\s\x{00}-\x{1F}\x{7F}]+/u', ' ', self::text($s)));
    }

    /** Plain text: line breaks kept (three at most in a row), no control or direction-override characters. */
    private static function text(string $s): string
    {
        if (!mb_check_encoding($s, 'UTF-8')) return '';
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $s = (string) preg_replace('/[\x{00}-\x{08}\x{0B}\x{0C}\x{0E}-\x{1F}\x{7F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $s);
        return trim((string) preg_replace("/\n{4,}/", "\n\n\n", $s));
    }
}
