<?php
namespace WorkforceOne\Journey;

if (!defined('ABSPATH')) exit;

/**
 * Someone's first days (3.31.222, docs/tasks/employee-journey.md): when each step is due, who owes it, who may do what, and when to remind.
 * Dates are worked out from the first day, never stored, so moving that day moves every open step. Pure: no WordPress calls.
 * Tests: tests/unit/JourneyTest.php.
 */
final class JourneyRules
{
    /** Who a step can be given to. hr, it and payroll are groups: a department, people chosen by name, or both. */
    public const OWNERS = ['hr', 'manager', 'it', 'payroll', 'employee'];
    public const GROUPS = ['hr', 'it', 'payroll'];
    public const MAX_OFFSET = 60;
    /** The steps of one list section, and of one person. */
    public const MAX_STEPS = 60;
    public const TITLE = 120;
    public const NAME = 120;
    public const REASON = 300;
    /** The step the plugin adds by itself for someone who is not in Employees yet: working days from the first day. */
    public const ADD_OFFSET = -3;
    /** Working days after the due day until the second and last reminder. */
    public const LATE_AFTER = 2;
    /** Reminders go out from this hour on working days. */
    public const FROM_HOUR = 9;
    /** Someone who declined is deleted after so many months. */
    public const KEEP_MONTHS = 6;

    public static function isDate(string $d): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    public static function addDays(string $day, int $n): string
    {
        return gmdate('Y-m-d', (int) strtotime($day . ' 12:00:00 UTC') + $n * 86400);
    }

    /** @param list<int> $weekdays the company's working days, 0 = Sunday; none set: every day works @param array<string,mixed> $holidays day => anything */
    public static function works(string $day, array $weekdays, array $holidays): bool
    {
        return !isset($holidays[$day]) && (!$weekdays || in_array((int) gmdate('w', (int) strtotime($day . ' 12:00:00 UTC')), $weekdays, true));
    }

    /**
     * The nth working day before (n below 0) or after a day; 0 is the day itself, whatever it is.
     * @param list<int> $weekdays @param array<string,mixed> $holidays
     */
    public static function shift(string $day, int $n, array $weekdays, array $holidays): string
    {
        $step = $n < 0 ? -1 : 1;
        // A year of days off in a row is no calendar: then plain days, never an endless loop.
        for ($left = abs($n), $guard = 0; $left > 0; ) {
            $day = self::addDays($day, $step);
            if (++$guard > 400 || self::works($day, $weekdays, $holidays)) $left--;
        }
        return $day;
    }

    /**
     * When a step is due. Nothing is due before $floor (the day the person was put on the road, the day was last moved, or the step was added).
     * @param list<int> $weekdays @param array<string,mixed> $holidays
     */
    public static function due(string $anchor, int $offset, string $floor, array $weekdays, array $holidays): string
    {
        $d = self::shift($anchor, max(-self::MAX_OFFSET, min(self::MAX_OFFSET, $offset)), $weekdays, $holidays);
        return $floor !== '' && $d < $floor ? $floor : $d;
    }

    /** The days whose holidays due() may need. @return array{0:string,1:string} */
    public static function span(string $from, string $to): array
    {
        return [self::addDays($from, -self::MAX_OFFSET * 3), self::addDays($to, self::MAX_OFFSET * 3)];
    }

    /** late | today | soon (the next two weeks) | later */
    public static function when(string $due, string $today): string
    {
        if ($due < $today) return 'late';
        if ($due === $today) return 'today';
        return $due <= self::addDays($today, 14) ? 'soon' : 'later';
    }

    /**
     * Which reminder to send now: 0 none, 1 on the due day, 2 once more two working days later. After a stop only the latest one.
     * A due day that moved starts again.
     * @param list<int> $weekdays @param array<string,mixed> $holidays
     */
    public static function stage(string $due, string $today, ?string $remindedDue, int $remindedStage, array $weekdays, array $holidays): int
    {
        if ($today < $due) return 0;
        $now = $today >= self::shift($due, self::LATE_AFTER, $weekdays, $holidays) ? 2 : 1;
        return $now > ($remindedDue === $due ? $remindedStage : 0) ? $now : 0;
    }

    /**
     * Who has not heard of a step yet: everyone it is asked of now who was not told, by person and not by the name of their group, so someone who
     * joins IT later hears of what IT still has.
     * @param list<int> $to owes()['to'] @param string|null $toldAt null = nobody was told (also after a first day that moved) @param string $told ids, "3,8"
     * @return array{new:list<int>,fresh:bool,ids:list<int>} fresh: none of them was told, so the reminders begin again; ids: who will have been told, to be kept
     */
    public static function untold(array $to, ?string $toldAt, string $told): array
    {
        $was = $toldAt === null ? [] : array_values(array_filter(array_map('intval', explode(',', $told))));
        $new = array_values(array_diff($to, $was));
        $fresh = $new && count($new) === count($to);
        // In other hands altogether, who had it before is forgotten: when it comes back to them, they are told again.
        return ['new' => $new, 'fresh' => $fresh, 'ids' => $fresh ? $new : array_values(array_unique(array_merge($was, $new)))];
    }

    /** Where the person stands: before | week. Someone whose steps are all done is simply at work. */
    public static function station(string $anchor, string $today): string
    {
        return $today < $anchor ? 'before' : 'week';
    }

    /**
     * Who owes a step now. With nobody there it is HR's, and it says why.
     * @param array{groups:array<string,list<int>>,manager:int,manager_ok:bool,substitute:int,employee:int,employee_ok:bool} $f groups: people with an
     *        account; manager 0 = none; *_ok: active, with an account; substitute: the manager's, 0 = none
     * @return array{to:list<int>,as:string,why:string} employee ids; as: who it is asked of now; why: '' | group | no_manager | manager | no_account | not_added
     */
    public static function owes(string $owner, array $f): array
    {
        $hr = $f['groups']['hr'] ?? [];
        if ($owner === 'manager') {
            $to = array_values(array_unique(array_filter([$f['manager_ok'] ? $f['manager'] : 0, $f['substitute']])));
            return $to ? ['to' => $to, 'as' => 'manager', 'why' => ''] : ['to' => $hr, 'as' => 'hr', 'why' => $f['manager'] ? 'manager' : 'no_manager'];
        }
        if ($owner === 'employee') {
            return $f['employee'] && $f['employee_ok'] ? ['to' => [$f['employee']], 'as' => 'employee', 'why' => ''] : ['to' => $hr, 'as' => 'hr', 'why' => $f['employee'] ? 'no_account' : 'not_added'];
        }
        $to = $f['groups'][$owner] ?? [];
        return $to ? ['to' => $to, 'as' => $owner, 'why' => ''] : ['to' => $hr, 'as' => 'hr', 'why' => $owner === 'hr' ? '' : 'group'];
    }

    /**
     * What someone is to a person on the road: hr | manager | it, payroll (their own steps) | employee; none: they do not see them at all.
     * @param array{employee:int,hr:bool,groups:list<string>} $me employee 0 = none; hr also for a WordPress administrator
     * @param array{manager:int,substitute:int,employee:int} $road
     * @return list<string>
     */
    public static function roles(array $me, array $road): array
    {
        $out = $me['hr'] ? ['hr'] : [];
        if ($me['employee']) {
            // Never their own manager's view of themselves.
            if ($me['employee'] !== $road['employee'] && in_array($me['employee'], [$road['manager'], $road['substitute']], true)) $out[] = 'manager';
            if ($me['employee'] === $road['employee']) $out[] = 'employee';
        }
        foreach ($me['groups'] as $g) if ($g !== 'hr' && in_array($g, self::GROUPS, true)) $out[] = $g;
        return $out;
    }

    /** Whether they see a step. @param list<string> $roles roles() @param array{to:list<int>} $owes owes() */
    public static function sees(array $roles, string $owner, array $owes, int $me): bool
    {
        return in_array('hr', $roles, true) || in_array('manager', $roles, true) || in_array($owner, $roles, true) || ($me && in_array($me, $owes['to'], true));
    }

    /** Whether they can say it is done: who it is asked of, or HR. One that only the real thing closes: nobody. @param list<string> $roles @param array{to:list<int>} $owes */
    public static function ticks(array $roles, string $system, array $owes, int $me): bool
    {
        return $system === '' && (in_array('hr', $roles, true) || ($me && in_array($me, $owes['to'], true)));
    }

    /** Whether they can undo it: who said it was done, or HR. @param list<string> $roles */
    public static function undoes(array $roles, string $system, int $doneBy, int $user): bool
    {
        return $system === '' && (in_array('hr', $roles, true) || ($user && $doneBy === $user));
    }

    /** Whether nothing is left: every step closed, the person in Employees, and their first day here. */
    public static function complete(int $open, bool $linked, string $anchor, string $today): bool
    {
        return $open === 0 && $linked && $today >= $anchor;
    }

    /** A first day HR may write: from a month ago to a year ahead. */
    public static function dayOk(string $day, string $today): bool
    {
        return self::isDate($day) && $day >= self::addDays($today, -31) && $day <= self::addDays($today, 366);
    }

    /** One line of text as kept: no control characters, single spaces. */
    public static function line(string $s, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $s)), 0, $max);
    }

    /**
     * Someone typed by their whole name instead of chosen from the list: their id when exactly one person has it, else -1.
     * @param iterable<object> $people id, name
     */
    public static function named(string $typed, iterable $people): int
    {
        $key = function (string $s): string { return mb_strtolower(self::line($s, 250)); };
        $want = $key($typed);
        $found = [];
        foreach ($people as $p) if ($want !== '' && $key((string) $p->name) === $want) $found[] = (int) $p->id;
        return count($found) === 1 ? $found[0] : -1;
    }

    /**
     * What a pick list gave: "Name · #12" is 12 only while the name is theirs (a name typed over the one that was there keeps its number); else the
     * whole name, when exactly one person has it.
     * @param int $id the number in it, below 1 = none @param array<int,object> $people the active ones: id, name
     */
    public static function chosen(string $typed, int $id, array $people): int
    {
        if ($id < 1) return self::named($typed, $people);
        $name = (string) preg_replace('/\s*·?\s*#?\d+\s*$/u', '', $typed);
        $found = self::named($name, array_filter($people, function ($p) use ($id) { return (int) $p->id === $id; }));
        return $found > 0 ? $found : self::named($name, $people);
    }

    /** The offset from "how many" and "before | on | after"; null when it is not one. */
    public static function offset(string $days, string $side): ?int
    {
        if ($side === 'on') return 0;
        if (!in_array($side, ['before', 'after'], true) || !preg_match('/^\d{1,2}$/', trim($days)) || (int) $days > self::MAX_OFFSET) return null;
        return $side === 'before' ? -(int) $days : (int) $days;
    }

    /**
     * The groups as saved: a department (0 = none) and people by employee id.
     * @param mixed $v @return array<string,array{department:int,people:list<int>}>
     */
    public static function groups($v): array
    {
        $out = [];
        foreach (self::GROUPS as $g) {
            $x = is_array($v) && isset($v[$g]) && is_array($v[$g]) ? $v[$g] : [];
            $out[$g] = ['department' => max(0, (int) ($x['department'] ?? 0)),
                'people' => array_values(array_unique(array_filter(array_map('intval', is_array($x['people'] ?? null) ? $x['people'] : []), function ($i) { return $i > 0; })))];
        }
        return $out;
    }

    /**
     * What one person's daily message counts.
     * @param list<array{stage:int,to:list<int>,employee:int,just?:list<int>}> $steps the steps to remind about today; just: told of it a moment ago @param list<int> $hr
     * @return array<int,array{own:int,due:int,late:int,others:int}> employee id => own: of their own first days; due, late: of a new colleague's, theirs to do;
     *         others: late with someone else (HR, at the second reminder)
     */
    public static function digest(array $steps, array $hr): array
    {
        $out = [];
        $add = function (int $e, string $k) use (&$out) {
            if (!isset($out[$e])) $out[$e] = ['own' => 0, 'due' => 0, 'late' => 0, 'others' => 0];
            $out[$e][$k]++;
        };
        foreach ($steps as $s) {
            foreach ($s['to'] as $e) $add($e, $e === $s['employee'] ? 'own' : ($s['stage'] > 1 ? 'late' : 'due'));
            if ($s['stage'] > 1) foreach (array_diff($hr, $s['to'], $s['just'] ?? []) as $e) $add($e, 'others');
        }
        return $out;
    }
}
