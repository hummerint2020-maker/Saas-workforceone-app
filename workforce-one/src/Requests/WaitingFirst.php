<?php
namespace WorkforceOne\Requests;

if (!defined('ABSPATH')) exit;

/**
 * My requests, waiting first (3.31.202, docs/tasks/requests-waiting-first.md): which part of the page a request is in, and how far it is.
 * An item is a request as the page's providers give it (key, state, when, ...), with 'path' (approval_paths() with $times: each step
 * has 'at') and the keys the providers add for this page: since, done_at, ready_at, hr_step, keep (an approved leave still to come: History shows it
 * whenever it was asked for), late (waiting too long with no levels to say so). Dates are "Y-m-d" or "Y-m-d H:i:s" in the
 * site's time. Pure: no WordPress calls; codes and numbers only, the template writes the words.
 */
final class WaitingFirst
{
    /** Days an HR letter stays in "Ready for you" (owner, 2026-12-22). */
    public const READY_DAYS = 14;
    /** Requests on a page of the whole history ("Show older"). */
    public const PER_PAGE = 40;

    /** The first day whose requests History shows before "Show older": the first of the month before this one. */
    public static function cutoff(string $today): string
    {
        return gmdate('Y-m-01', (int) strtotime(substr($today, 0, 7) . '-01 -1 month'));
    }

    /** When something last happened to a request: it was sent, a level decided it, or it was closed. */
    public static function activity(array $item): string
    {
        $at = [(string) ($item['when'] ?? ''), (string) ($item['done_at'] ?? '')];
        foreach (self::steps($item) as $s) $at[] = (string) ($s['at'] ?? '');
        return (string) max($at);
    }

    /** A letter to download or collect, for its first days. */
    public static function isReady(array $item, string $today): bool
    {
        $at = substr((string) ($item['ready_at'] ?? ''), 0, 10);
        if ($at === '' || $at === '0000-00-00' || ($item['state'] ?? '') !== 'approved') return false;
        return self::days($at, $today) < self::READY_DAYS;
    }

    /** Calendar days from a time to today; null when the time is not known. */
    public static function waitDays(string $since, string $today): ?int
    {
        $at = substr($since, 0, 10);
        if ($at === '' || $at === '0000-00-00' || !strtotime($at)) return null;
        return max(0, self::days($at, $today));
    }

    /**
     * How far a waiting request is. 'n' of 'm' counts the levels that are needed (a skipped one is not); 0 of 0 when the request has no
     * levels. 'who' is '' when nobody can be named.
     * @return array{segments:list<string>,n:int,m:int,who:string,since:string,late:bool}
     */
    public static function progress(array $item): array
    {
        $steps = array_values(array_filter(self::steps($item), static function ($s) { return $s['state'] !== 'skipped'; }));
        $since = '';
        if ($steps && !empty($item['hr_step']) && !self::now($steps)) {   // the managers approved a correction: HR has it
            $since = (string) max(array_map(static function ($s) { return (string) ($s['at'] ?? ''); }, $steps));
            $steps[] = ['state' => 'now', 'who' => '', 'label' => (string) $item['hr_step'], 'at' => $since];
        }
        $n = self::now($steps);
        if (!$n) return ['segments' => ['now'], 'n' => 0, 'm' => 0, 'who' => !$steps ? (string) ($item['hr_step'] ?? '') : '', 'since' => (string) ($item['since'] ?? ''), 'late' => !empty($item['late'])];
        $step = $steps[$n - 1];
        $who = (string) ($step['who'] ?? '');
        $at = (string) ($step['at'] ?? '');
        return ['segments' => array_map(static function ($s) { return $s['state'] === 'done' ? 'done' : ($s['state'] === 'now' ? 'now' : 'next'); }, $steps),
            'n' => $n, 'm' => count($steps), 'who' => $who !== '' ? $who : (string) ($step['label'] ?? ''),
            'since' => $at !== '' ? $at : (string) ($item['since'] ?? ''), 'late' => !empty($item['path']['overdue'])];
    }

    /**
     * The page's parts, each newest first as given. Every waiting request is in 'waiting', however old. 'older': History has more than
     * what it shows ($all: no two months' limit, one page of the whole history).
     * @param list<array<string,mixed>> $items
     * @return array{waiting:list<array<string,mixed>>,ready:list<array<string,mixed>>,history:list<array<string,mixed>>,older:bool}
     */
    public static function group(array $items, string $today, bool $all = false): array
    {
        $out = ['waiting' => [], 'ready' => [], 'history' => [], 'older' => false];
        $from = self::cutoff($today);
        foreach ($items as $it) {
            if ($it['state'] === 'waiting') $out['waiting'][] = $it;
            elseif (self::isReady($it, $today)) $out['ready'][] = $it;
            elseif ($all || !empty($it['keep']) || self::activity($it) >= $from) $out['history'][] = $it;
            else $out['older'] = true;
        }
        return $out;
    }

    /**
     * Requests by the month they were sent in, in the order given. @param list<array<string,mixed>> $items
     * @return array<string,list<array<string,mixed>>> "2026-12" => requests
     */
    public static function months(array $items): array
    {
        $out = [];
        foreach ($items as $it) $out[substr((string) $it['when'], 0, 7)][] = $it;
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private static function steps(array $item): array
    {
        return array_values((array) ($item['path']['steps'] ?? []));
    }

    /** The place (from 1) of the level deciding now, or 0. @param list<array<string,mixed>> $steps */
    private static function now(array $steps): int
    {
        foreach ($steps as $i => $s) if ($s['state'] === 'now') return $i + 1;
        return 0;
    }

    private static function days(string $from, string $to): int
    {
        return (int) round((strtotime(substr($to, 0, 10) . ' 12:00:00') - strtotime($from . ' 12:00:00')) / 86400);
    }
}
