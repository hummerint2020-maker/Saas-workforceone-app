<?php
namespace WorkforceOne\Approvals;

if (!defined('ABSPATH')) exit;

/**
 * The rules of "Your last decisions" in My approvals (3.31.203, docs/tasks/approvals-overdue-first.md): one row for each request the person
 * decided, the newest decision, the last FIRST of them, and pages of PER_PAGE once "Show older" is opened (two months, as My requests).
 */
final class LastDecisions
{
    public const FIRST = 5;
    public const PER_PAGE = 20;
    /** How many of each kind are read: first for the page, then for "Show older". */
    public const READ = 30;
    public const READ_ALL = 500;
    /** What cx_close() writes on a correction the system closed: in the language of whoever's action closed it, so each language shipped. */
    public const CLOSED_NOTES = ['Closed automatically: the day is now a leave, a holiday or a day off.', 'أُغلق تلقائيًا: أصبح اليوم إجازة أو عطلة أو يوم راحة.'];

    /**
     * Newest first, one row for each request (each round of it, when the engine keeps rounds); an answer to a colleague is its own row.
     * @param list<array<string,mixed>> $rows @return list<array<string,mixed>>
     */
    public static function merge(array $rows): array
    {
        usort($rows, static function ($a, $b) {
            return strcmp((string) $b['at'], (string) $a['at']) ?: (((int) $b['request'] <=> (int) $a['request']) ?: (strcmp((string) $a['type'], (string) $b['type']) ?: ((int) $b['id'] <=> (int) $a['id'])));
        });
        $out = [];
        $seen = [];
        foreach ($rows as $r) {
            $answer = in_array($r['decision'], ['accepted', 'declined'], true);
            // A leave can be cancelled in rounds: rounds decided with no level differ by their time.
            $round = $r['type'] === 'leave_cancellation' ? ((int) $r['request'] ?: (string) $r['at']) : '';
            $key = $r['type'] . '|' . (int) $r['id'] . '|' . $round . ($answer ? '|answer' : '');
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $out[] = $r;
        }
        return $out;
    }

    /**
     * What to show: the last ones, or a page of the last two months.
     * @param list<array<string,mixed>> $rows merge()
     * @return array{rows:list<array<string,mixed>>,older:bool,more:bool}
     */
    public static function page(array $rows, bool $all, int $page, string $cutoff): array
    {
        if (!$all) {
            $older = count(array_filter(array_slice($rows, self::FIRST), static function ($r) use ($cutoff) { return (string) $r['at'] >= $cutoff; })) > 0;
            return ['rows' => array_slice($rows, 0, self::FIRST), 'older' => $older, 'more' => false];
        }
        $page = max(1, $page);
        return ['rows' => array_slice($rows, self::PER_PAGE * ($page - 1), self::PER_PAGE), 'older' => false, 'more' => count($rows) > self::PER_PAGE * $page];
    }

    /**
     * What became of the request after the person said yes: '' (as they decided, or still going), rejected, withdrawn or cancelled.
     * @param string $status the request's own status, in its table's words
     * @param string $engine the status of the approval request this decision was a level of, or '': closed while it waited for the next level is
     *                       the employee withdrawing it, unless the system closed it (then the request itself says rejected)
     */
    public static function after(string $decision, string $status, string $engine = ''): string
    {
        if (!in_array($decision, ['approved', 'accepted'], true)) return '';
        $s = strtolower($status);
        if ($engine === 'REJECTED') return 'rejected';
        if ($engine === 'CANCELLED') return $s === 'rejected' ? 'cancelled' : 'withdrawn';
        if ($s === 'rejected') return 'rejected';
        if ($s === 'withdrawn') return 'withdrawn';
        return $s === 'cancelled' ? 'cancelled' : '';
    }

    /** Who decides it now, from its path: the level's person, else the level. '' when no level is open. @param array<string,mixed>|null $path approval_paths() */
    public static function now(?array $path): string
    {
        foreach ((array) ($path['steps'] ?? []) as $s) if ($s['state'] === 'now') return (string) ($s['who'] !== '' ? $s['who'] : $s['label']);
        return '';
    }
}
