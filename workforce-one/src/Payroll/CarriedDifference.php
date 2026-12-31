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
     * @return array{remove:list<object>,check:list<object>,months:list<string>} the adjustments carried from $month, the corrections whose difference is said to be
     *         carried, or could not be, and is in none of them (somebody has to look), and the months those adjustments are in
     */
    public static function match(array $adjustments, array $corrections, string $month): array
    {
        $by = [];
        foreach ($corrections as $c) $by[(int) $c->id] = $c;
        $remove = $months = $found = [];
        foreach ($adjustments as $a) {
            if ((string) $a->month <= $month || !preg_match('/^' . preg_quote(self::BEGINS, '/') . '(\d+) for (\d{4}-\d{2}-\d{2}) /', (string) $a->reason, $m)) continue;
            $c = $by[(int) $m[1]] ?? null;
            if (!$c || (string) $c->work_date !== $m[2] || substr($m[2], 0, 7) !== $month || (int) $c->employee_id !== (int) $a->employee_id || (string) $a->reason !== self::reason((int) $m[1], $m[2])) continue;
            $remove[] = $a;
            $found[(int) $c->id] = true;
            $months[(string) $a->month] = (string) $a->month;
        }
        ksort($months);
        $check = [];
        foreach ($corrections as $c) if (trim((string) ($c->payroll_note ?? '')) !== '' && !isset($found[(int) $c->id])) $check[] = $c;
        return ['remove' => $remove, 'check' => $check, 'months' => array_values($months)];
    }

    /** The months in a link, as "2026-11,2026-12"; anything else in it is left out. @return list<string> */
    public static function months(string $csv): array
    {
        return array_values(array_unique(array_filter(explode(',', substr($csv, 0, 400)), static function ($m) { return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $m); })));
    }
}
