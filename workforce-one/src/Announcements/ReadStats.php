<?php
namespace WorkforceOne\Announcements;

if (!defined('ABSPATH')) exit;

/**
 * Who has read an announcement: the numbers of its page. A row: active, state (in | no_account), department, opened, confirmed.
 * Someone who left before reading it is not waited for.
 *
 * Pure: no WordPress calls.
 */
final class ReadStats
{
    /** done | opened (an important one opened, not confirmed) | waiting | no_account | left */
    public static function of(object $r, bool $important): string
    {
        $done = $important ? !empty($r->confirmed_at) : !empty($r->opened_at);
        if ($done) return 'done';
        if (!(int) $r->active) return 'left';
        if ((string) $r->state === 'no_account') return 'no_account';
        return $important && !empty($r->opened_at) ? 'opened' : 'waiting';
    }

    /** @param iterable<object> $rows @return array{total:int,done:int,opened:int,waiting:int,no_account:int,left:int} */
    public static function summary(iterable $rows, bool $important): array
    {
        $n = ['total' => 0, 'done' => 0, 'opened' => 0, 'waiting' => 0, 'no_account' => 0, 'left' => 0];
        foreach ($rows as $r) {
            $s = self::of($r, $important);
            $n[$s]++;
            if ($s !== 'left' && $s !== 'no_account') $n['total']++;
        }
        return $n;
    }

    /** @param iterable<object> $rows @return array<string,array{done:int,total:int}> department name => numbers, by name; '' (none) last */
    public static function byDepartment(iterable $rows, bool $important): array
    {
        $out = [];
        foreach ($rows as $r) {
            $s = self::of($r, $important);
            if ($s === 'left' || $s === 'no_account') continue;
            $k = (string) ($r->department ?? '');
            $out[$k] = $out[$k] ?? ['done' => 0, 'total' => 0];
            $out[$k]['total']++;
            if ($s === 'done') $out[$k]['done']++;
        }
        uksort($out, static function ($a, $b) { return [$a === '', $a] <=> [$b === '', $b]; });
        return $out;
    }

    public static function percent(int $n, int $total): int
    {
        return $total > 0 ? (int) max(0, min(100, floor($n / $total * 100))) : 0;
    }
}
