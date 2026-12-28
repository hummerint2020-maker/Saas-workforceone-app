<?php
namespace WorkforceOne\Attendance;

if (!defined('ABSPATH')) exit;

/**
 * Signing in before the shift starts (3.31.225, docs/tasks/early-sign-in.md): when the button opens, and what of the time before the start
 * counts. That time is not work; only approved overtime in it is. Times are site-local timestamps, seconds. Pure: no WordPress calls.
 */
final class EarlySignIn
{
    /** The most minutes a shift can open before its start. */
    public const MAX = 180;

    /** @param mixed $v */
    public static function minutes($v): int
    {
        return max(0, min(self::MAX, is_scalar($v) ? (int) $v : 0));
    }

    /**
     * An approved overtime window on the shift's clock, or null when it is empty. On a shift that ends after midnight (22:00–06:00), a window
     * between its end and the next start is on the side it is nearer to: 06:00–08:00 is the next morning, after the shift (3.31.92: it was
     * put before the shift on the same day and never counted); 20:00–22:00 stays before it.
     * @param array{start:string,end:string} $w 'H:i' or 'H:i:s' @return array{0:int,1:int}|null
     */
    public static function place(string $date, int $start, int $end, array $w): ?array
    {
        $from = (int) strtotime($date . ' ' . $w['start']);
        $to = (int) strtotime($date . ' ' . $w['end']);
        if ($to <= $from) return null;
        if ($end - $start < 86400 && gmdate('Y-m-d', $end) !== $date) {
            $morningEnd = $end - 86400;   // the shift's end, on the work date's clock
            if ($to <= $morningEnd || ($from >= $morningEnd && $to <= $start && $from - $morningEnd <= $start - $to)) { $from += 86400; $to += 86400; }
        }
        return [$from, $to];
    }

    /** The approved windows before the shift, placed, oldest first. @param array<int,array{start:string,end:string}> $windows @return list<array{0:int,1:int}> */
    public static function before(string $date, int $start, int $end, array $windows): array
    {
        $out = [];
        foreach ($windows as $w) {
            $p = self::place($date, $start, $end, $w);
            if ($p && $p[0] < $start) $out[] = [$p[0], min($p[1], $start)];
        }
        sort($out);
        return $out;
    }

    /**
     * When Sign In opens: the shift's minutes before its start, and earlier through approved overtime that runs up to there without a gap;
     * never before the shift's own day.
     * @param list<array{0:int,1:int}> $before before() @return array{opens:int,overtime:array{0:int,1:int}|null} overtime: the one that opened it
     */
    public static function opens(int $start, int $minutes, array $before): array
    {
        $opens = max($start - self::minutes($minutes) * 60, (int) strtotime(gmdate('Y-m-d', $start)));
        $ot = null;
        foreach (array_reverse($before) as $w) {
            if ($w[1] < $opens) continue;   // a gap: this one does not reach it, an earlier and longer one may
            if ($w[0] >= $opens) continue;
            $opens = $w[0];
            $ot = [$w[0], max($w[1], $ot[1] ?? 0)];
        }
        return ['opens' => $opens, 'overtime' => $ot];
    }

    /**
     * What counts of a day: approved overtime before the shift that was attended, and everything from the shift's start.
     * @param list<array{0:int,1:int}> $before before() @return list<array{0:int,1:int}> in order, none overlapping
     */
    public static function counted(int $in, int $out, int $start, array $before): array
    {
        $parts = [];
        foreach ($before as $w) $parts[] = [max($w[0], $in), min($w[1], $start, $out)];
        $parts[] = [max($start, $in), $out];
        $list = [];
        foreach ($parts as $p) {
            if ($p[1] <= $p[0]) continue;
            $n = count($list);
            if ($n && $p[0] <= $list[$n - 1][1]) $list[$n - 1][1] = max($list[$n - 1][1], $p[1]);
            else $list[] = $p;
        }
        return $list;
    }

    /** @param list<array{0:int,1:int}> $counted counted() */
    public static function seconds(array $counted): int
    {
        $s = 0;
        foreach ($counted as $p) $s += $p[1] - $p[0];
        return $s;
    }

    /** When the time of someone who signed in early starts to count: their Sign In when it was overtime, else the next that counts. @param list<array{0:int,1:int}> $before */
    public static function countsFrom(int $in, int $start, array $before): int
    {
        if ($in >= $start) return $in;
        foreach ($before as $w) if ($in < $w[1]) return max($in, $w[0]);
        return $start;
    }

    /**
     * Break minutes inside the time that counts. A break outside it takes nothing off.
     * @param array<int,array{0:int,1:int,2:int}> $breaks start, end, the minutes recorded for it @param list<array{0:int,1:int}> $counted
     */
    public static function breakMinutes(array $breaks, array $counted): int
    {
        $sum = 0;
        foreach ($breaks as $b) {
            $in = 0;
            foreach ($counted as $p) $in += max(0, min($b[1], $p[1]) - max($b[0], $p[0]));
            $sum += $in >= $b[1] - $b[0] ? $b[2] : min($b[2], intdiv($in, 60));
        }
        return $sum;
    }
}
