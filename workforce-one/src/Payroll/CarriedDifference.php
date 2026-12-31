<?php
namespace WorkforceOne\Payroll;

if (!defined('ABSPATH')) exit;

/**
 * The difference an attendance correction of a closed month carries to a later one (docs/tasks/money-atomic.md §11): how its adjustment is worded, and which
 * adjustments of later months a month takes back when it is reopened, as it is then worked out from the corrected attendance again. Pure: no WordPress calls.
 */
final class CarriedDifference
{
    /** How each of them begins: narrows the search, match() decides. */
    public const BEGINS = 'Attendance correction #';

    /** The adjustment's reason. Never changed: it is how the rows already on a site are known. */
    public static function reason(int $correctionId, string $date): string
    {
        return self::BEGINS . $correctionId . ' for ' . $date . ' (closed month ' . substr($date, 0, 7) . ')';
    }

    /**
     * @param object[] $adjustments id, employee_id, month, kind, reason: of any month
     * @param object[] $corrections id, employee_id, work_date, payroll_note: the approved corrections of $month
     * @return array{remove:list<object>,check:list<object>,left:list<object>,months:list<string>} the adjustments carried from $month; for somebody to look at, the
     *         corrections whose difference is said to be carried, or could not be, and is in none of them, and the adjustments that are worded like one of $month
     *         and are none; and the months the first ones are in
     */
    public static function match(array $adjustments, array $corrections, string $month): array
    {
        $by = [];
        foreach ($corrections as $c) $by[(int) $c->id] = $c;
        $remove = $months = $found = $left = [];
        foreach ($adjustments as $a) {
            if ((string) $a->month <= $month || !preg_match('/^' . preg_quote(self::BEGINS, '/') . '(\d+) for (\d{4}-\d{2}-\d{2})(?!\d)/', (string) $a->reason, $m) || substr($m[2], 0, 7) !== $month) continue;
            $c = $by[(int) $m[1]] ?? null;
            if (!$c || (string) $c->work_date !== $m[2] || (int) $c->employee_id !== (int) $a->employee_id || (string) $a->reason !== self::reason((int) $m[1], $m[2])) {
                $left[] = [(int) $m[1] . ' ' . (int) $a->employee_id, $a];
                continue;
            }
            $remove[] = $a;
            $found[(int) $c->id] = true;
            $months[(string) $a->month] = (string) $a->month;
        }
        ksort($months);
        $check = [];
        foreach ($corrections as $c) if (trim((string) ($c->payroll_note ?? '')) !== '' && !isset($found[(int) $c->id])) $check[] = $c;
        $said = array_map(static function ($c) { return (int) $c->id . ' ' . (int) $c->employee_id; }, $check);   // each once
        $left = array_column(array_filter($left, static function ($x) use ($said) { return !in_array($x[0], $said, true); }), 1);
        return ['remove' => $remove, 'check' => $check, 'left' => $left, 'months' => array_values($months)];
    }

    /** The months in a link, as "2026-11,2026-12"; anything else in it is left out. @return list<string> */
    public static function months(string $csv): array
    {
        return array_values(array_unique(array_filter(explode(',', substr($csv, 0, 400)), static function ($m) { return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $m); })));
    }
}
