<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * AI on reports: what stands out in a computed answer, written by the plugin (3.31.201, docs/tasks/ai-answers.md). The first
 * sentence answers the question with its main number; the rest, most important first, say who or what stands out, how
 * concentrated it is and how it compares with before. Call 2 sends them so the AI has something to say beyond the table (it may
 * not calculate), and they are shown in place of its words when those cannot be used.
 *
 * Every figure comes from the result: names only from the rows sent (ReportQueries::MAX_ROWS), counts over all rows only when the
 * result holds them all. Never a reason and never a judgement about a person.
 *
 * Pure: no WordPress calls and no translation files (the answer's language can differ from the site's).
 */
final class ReportFacts
{
    /** A group (a department, a day) is compared only from this many people or expected days: the owner's smallest group. */
    public const MIN_GROUP = 3;
    /** The attendance or punctuality rate before is said only when it moved by this many points (as the weekly summary). */
    public const RATE_STEP = 2;
    private const RATES = ['attendance_rate', 'punctuality_rate', 'rate', 'office_share'];
    private const MINUTES = ['late_minutes', 'early_minutes'];

    /** What a count of a metric is called: [en one, en many, ar one, ar two, ar 3-10, ar 11+]. */
    private const COUNTED = [
        'present' => ['on-time day', 'on-time days', 'يوم حضور في الميعاد', 'يومين حضور في الميعاد', 'أيام حضور في الميعاد', 'يوم حضور في الميعاد'],
        'late' => ['late arrival', 'late arrivals', 'مرة تأخير واحدة', 'مرتين تأخير', 'مرات تأخير', 'مرة تأخير'],
        'absent' => ['absent day', 'absent days', 'يوم غياب واحد', 'يومين غياب', 'أيام غياب', 'يوم غياب'],
        'missing_sign_out' => ['missing sign-out', 'missing sign-outs', 'مرة واحدة من غير تسجيل انصراف', 'مرتين من غير تسجيل انصراف', 'مرات من غير تسجيل انصراف', 'مرة من غير تسجيل انصراف'],
        'leave_days' => ['leave day', 'leave days', 'يوم إجازة واحد', 'يومين إجازة', 'أيام إجازة', 'يوم إجازة'],
        'approved_requests' => ['approved leave request', 'approved leave requests', 'طلب إجازة متوافق عليه', 'طلبين إجازة متوافق عليهم', 'طلبات إجازة متوافق عليها', 'طلب إجازة متوافق عليه'],
        'pending_requests' => ['pending leave request', 'pending leave requests', 'طلب إجازة مستني موافقة', 'طلبين إجازة مستنيين موافقة', 'طلبات إجازة مستنية موافقة', 'طلب إجازة مستني موافقة'],
        'all' => ['request', 'requests', 'طلب واحد', 'طلبين', 'طلبات', 'طلب'],
        'waiting' => ['waiting request', 'waiting requests', 'طلب مستني', 'طلبين مستنيين', 'طلبات مستنية', 'طلب مستني'],
        'approved' => ['approved request', 'approved requests', 'طلب متوافق عليه', 'طلبين متوافق عليهم', 'طلبات متوافق عليها', 'طلب متوافق عليه'],
        'rejected' => ['rejected request', 'rejected requests', 'طلب مرفوض', 'طلبين مرفوضين', 'طلبات مرفوضة', 'طلب مرفوض'],
        'withdrawn' => ['withdrawn request', 'withdrawn requests', 'طلب مسحوب', 'طلبين مسحوبين', 'طلبات مسحوبة', 'طلب مسحوب'],
        'cancelled' => ['cancelled request', 'cancelled requests', 'طلب ملغي', 'طلبين ملغيين', 'طلبات ملغية', 'طلب ملغي'],
        'overdue' => ['overdue request', 'overdue requests', 'طلب متأخر', 'طلبين متأخرين', 'طلبات متأخرة', 'طلب متأخر'],
        'office_days' => ['office day', 'office days', 'يوم مكتب', 'يومين مكتب', 'أيام مكتب', 'يوم مكتب'],
        'home_days' => ['home day', 'home days', 'يوم شغل من البيت', 'يومين شغل من البيت', 'أيام شغل من البيت', 'يوم شغل من البيت'],
        'off_days' => ['day off', 'days off', 'يوم راحة', 'يومين راحة', 'أيام راحة', 'يوم راحة'],
        'not_set_days' => ['day not planned yet', 'days not planned yet', 'يوم لسه من غير خطة', 'يومين لسه من غير خطة', 'أيام لسه من غير خطة', 'يوم لسه من غير خطة'],
        'planned_office_absent' => ['planned office day missed', 'planned office days missed', 'يوم مكتب فيه غياب', 'يومين مكتب فيهم غياب', 'أيام مكتب فيها غياب', 'يوم مكتب فيه غياب'],
        'planned_office_present' => ['planned office day attended', 'planned office days attended', 'يوم مكتب فيه حضور', 'يومين مكتب فيهم حضور', 'أيام مكتب فيها حضور', 'يوم مكتب فيه حضور'],
        'came_unplanned' => ['day someone came when not planned', 'days someone came when not planned', 'يوم حضور من غير ما يكون في الخطة', 'يومين حضور من غير ما يكونوا في الخطة', 'أيام حضور من غير ما تكون في الخطة', 'يوم حضور من غير ما يكون في الخطة'],
        'changes' => ['change', 'changes', 'تغيير واحد', 'تغييرين', 'تغييرات', 'تغيير'],
    ];
    /** The short count beside a name, where the measure was already said: "Ali (5 times)". */
    private const SHORT = [
        'late' => ['time', 'times', 'مرة واحدة', 'مرتين', 'مرات', 'مرة'], 'missing_sign_out' => ['time', 'times', 'مرة واحدة', 'مرتين', 'مرات', 'مرة'],
        'absent' => ['day', 'days', 'يوم واحد', 'يومين', 'أيام', 'يوم'], 'leave_days' => ['day', 'days', 'يوم واحد', 'يومين', 'أيام', 'يوم'],
        'present' => ['day', 'days', 'يوم واحد', 'يومين', 'أيام', 'يوم'],
    ];
    /** Late and absent have verbs, which read better than "had …": [en was, en were, ar he, ar they, ar he did not, ar they did not]. */
    private const VERBS = ['late' => ['late', 'late', 'اتأخر', 'اتأخروا', 'ماتأخرش', 'ماتأخروش'], 'absent' => ['absent', 'absent', 'غاب', 'غابوا', 'ماغابش', 'ماغابوش']];
    private const PEOPLE = ['employee', 'employees', 'موظف واحد', 'موظفين اتنين', 'موظفين', 'موظف'];

    /** What a metric is called on its own (after "had …" / "عندهم …"). [en, ar] */
    private const NAMES = [
        'attendance_rate' => ['attendance rate', 'نسبة الحضور'], 'rate' => ['attendance rate', 'نسبة الحضور'], 'punctuality_rate' => ['punctuality rate', 'نسبة الالتزام بالميعاد'],
        'office_share' => ['share in the office', 'نسبة الموجودين في المكتب'], 'late_minutes' => ['time late', 'وقت التأخير'], 'early_minutes' => ['early leave time', 'وقت الانصراف البدري'],
        'present' => ['on-time days', 'حضور في الميعاد'], 'late' => ['late arrivals', 'تأخير'], 'absent' => ['absences', 'غياب'], 'missing_sign_out' => ['missing sign-outs', 'أيام من غير تسجيل انصراف'],
        'leave_days' => ['leave', 'إجازات'], 'approved_requests' => ['approved leave requests', 'طلبات إجازة متوافق عليها'], 'pending_requests' => ['pending leave requests', 'طلبات إجازة مستنية موافقة'],
        'all' => ['requests', 'طلبات'], 'waiting' => ['waiting requests', 'طلبات مستنية'], 'approved' => ['approved requests', 'طلبات متوافق عليها'], 'rejected' => ['rejected requests', 'طلبات مرفوضة'],
        'withdrawn' => ['withdrawn requests', 'طلبات مسحوبة'], 'cancelled' => ['cancelled requests', 'طلبات ملغية'], 'overdue' => ['overdue requests', 'طلبات متأخرة'],
        'office_days' => ['office days', 'أيام مكتب'], 'home_days' => ['home days', 'أيام شغل من البيت'], 'off_days' => ['days off', 'أيام راحة'], 'not_set_days' => ['days not planned yet', 'أيام لسه من غير خطة'],
        'planned_office_absent' => ['planned office days missed', 'أيام مكتب فيها غياب'], 'planned_office_present' => ['planned office days attended', 'أيام مكتب فيها حضور'],
        'came_unplanned' => ['days someone came when not planned', 'أيام حضور من غير ما تكون في الخطة'], 'changes' => ['changes', 'تغييرات'],
        'office' => ['in the office', 'في المكتب'], 'home' => ['at home', 'شغالين من البيت'], 'leave' => ['on leave', 'في إجازة'], 'business_trip' => ['on a business trip', 'في مأمورية'],
        'off' => ['off', 'راحة'], 'not_set' => ['not planned yet', 'لسه من غير خطة'],
    ];
    private const KINDS = [
        'leave' => ['leave', 'إجازة'], 'leave_cancellation' => ['leave cancellation', 'إلغاء إجازة'], 'overtime' => ['overtime', 'أوفرتايم'], 'early_leave' => ['early leave', 'انصراف بدري'],
        'correction' => ['attendance correction', 'تصحيح حضور'], 'shift_swap' => ['shift swap', 'تبديل شيفت'], 'schedule_change' => ['schedule change', 'تغيير جدول'],
    ];

    /**
     * The sentences, the answer first; [] when the result has nothing to say.
     * @param array<string,mixed> $res air_run()'s result (rows as shown; optional: people = in scope, context = scopeContext())
     * @return list<string>
     */
    public static function build(array $res, string $lang): array
    {
        switch ((string) ($res['kind'] ?? 'totals')) {
            case 'people': $out = ($res['scope']['employee'] ?? '') !== '' ? self::person($res, $lang) : self::people($res, $lang); break;
            case 'groups': $out = self::groups($res, $lang); break;
            case 'trend': $out = self::trend($res, $lang); break;
            case 'list': $out = self::lists($res, $lang); break;
            default: $out = isset($res['totals']['office_share']) ? self::day($res, $lang) : self::totals($res, $lang);
        }
        return array_values(array_filter(array_map(function ($s) use ($lang) { return $lang === 'ar' ? str_replace('%', '٪', Wording::digits((string) $s, $lang)) : (string) $s; }, $out), function ($s) { return $s !== ''; }));
    }

    /**
     * The weekly summary's facts (company or one department): its totals, the change from the week before, the lowest and highest
     * department and the one that dropped most. @param array<string,mixed> $stats ais_stats() @return list<string>
     */
    public static function week(array $stats, string $lang): array
    {
        $list = [];
        $down = null;
        foreach ((array) ($stats['departments'] ?? []) as $d) {
            $list[(string) $d['name']] = ['people' => self::MIN_GROUP, 'rate' => (int) $d['attendance_rate']];   // ais_stats() already left the smaller ones out
            if ($d['direction'] === 'down' && $d['diff'] >= self::RATE_STEP && ($down === null || $d['diff'] > $down['diff'])) $down = $d;
        }
        $a = (array) $stats['attendance'];
        return self::build(['kind' => 'totals', 'metric' => 'attendance_rate', 'period' => $stats['week'], 'compare_period' => $stats['previous_week'], 'totals' => $a['cur'], 'change' => $a['change'],
            'context' => self::scopeContext($list, []) + ($down !== null ? ['department_down' => $down] : [])], $lang);
    }

    /** The names of the metrics in the answer's language, for the AI (it must never write a field name). @param list<string> $keys @return array<string,string> */
    public static function labels(array $keys, string $lang): array
    {
        $o = [];
        foreach ($keys as $k) if (isset(self::NAMES[$k])) $o[$k] = self::NAMES[$k][$lang === 'ar' ? 1 : 0];
        return $o;
    }

    /**
     * What a question about totals is set against, from the days already computed for it: the lowest and highest department (only
     * those with MIN_GROUP people) and the day with the lowest rate (MIN_GROUP expected people). Rates only: no names of people.
     * @param array<string,array{people:int,rate:int}> $departments name => figures @param array<string,array{present:int,late:int,absent:int,rate:?int}> $days Trend::daily()
     * @return array<string,mixed>
     */
    public static function scopeContext(array $departments, array $days): array
    {
        $out = [];
        $d = array_filter($departments, function ($x) { return $x['people'] >= self::MIN_GROUP; });
        if (count($d) >= 2) {
            uasort($d, function ($a, $b) { return $a['rate'] <=> $b['rate']; });
            $n = array_keys($d);
            $low = $n[0]; $high = $n[count($n) - 1];
            if ($d[$low]['rate'] < $d[$high]['rate']) $out['departments'] = ['lowest' => ['name' => (string) $low, 'attendance_rate' => $d[$low]['rate']], 'highest' => ['name' => (string) $high, 'attendance_rate' => $d[$high]['rate']]];
        }
        $x = array_filter($days, function ($t) { return $t['rate'] !== null && $t['present'] + $t['late'] + $t['absent'] >= self::MIN_GROUP; });
        if (count($x) >= 3) {
            $low = null;
            foreach ($x as $date => $t) if ($low === null || $t['rate'] < $x[$low]['rate']) $low = $date;
            $max = max(array_column($x, 'rate'));
            if ($low !== null && $x[$low]['rate'] < $max) $out['lowest_day'] = ['date' => (string) $low, 'attendance_rate' => (int) $x[$low]['rate']];
        }
        return $out;
    }

    /**
     * The earlier period an unasked comparison uses: the same weekdays a week back for a week, the same part of the month before
     * for a month; null for anything else (one day, a free range), where a comparison would mislead. @return array{0:string,1:string}|null
     */
    public static function before(string $period, string $s, string $e): ?array
    {
        $shift = function (string $d, string $by): string { return gmdate('Y-m-d', (int) strtotime($d . ' 12:00:00 UTC ' . $by)); };
        if ($s === '' || $e <= $s) return null;
        if (in_array($period, ['this_week', 'last_week'], true)) return [$shift($s, '-7 days'), $shift($e, '-7 days')];
        if (substr($s, 8) !== '01' || substr($s, 0, 7) !== substr($e, 0, 7)) return null;
        $ps = $shift($s, '-1 month');
        $last = gmdate('Y-m-t', (int) strtotime($ps . ' 12:00:00 UTC'));
        $whole = $e === gmdate('Y-m-t', (int) strtotime($s . ' 12:00:00 UTC'));
        $pe = substr($ps, 0, 8) . substr($e, 8);
        return [$ps, $whole || $pe > $last ? $last : $pe];
    }

    // ------------------------------------------------------------------ the kinds of answer

    /** One row per employee: how many match and who leads, or the top of a ranking. @param array<string,mixed> $r @return list<string> */
    private static function people(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $m = (string) $r['metric'];
        $rows = (array) ($r['rows'] ?? []);
        $n = (int) ($r['rows_total'] ?? 0);
        $of = (int) ($r['people'] ?? 0);
        $f = $r['filter'] ?? null;
        $when = self::when($r, $lang);
        $out = [];
        if (is_array($f)) {
            $has = self::condition($m, (string) $f['op'], (int) $f['value'], $lang);
            if ($n === 0) return [$ar ? $has['none'] . " $when." : "Nobody $has[one] $when."];
            $who = self::n($n, self::PEOPLE, $lang);
            $total = $of > $n ? ($ar ? " من $of" : " of $of") : '';
            $out[] = $ar ? $who . $total . ' ' . ($n === 1 ? $has['one'] : $has['many']) . " $when."
                : ($total !== '' ? "$n$total employees" : $who) . ' ' . ($n === 1 ? $has['one'] : $has['many']) . " $when.";
        }
        if (!$rows) return $out ?: [$ar ? "مفيش بيانات $when." : "There is nothing to show $when."];
        $asc = (($rows[0][$m] ?? 0) < ($rows[count($rows) - 1][$m] ?? 0));
        $flat = !$asc && ($rows[0][$m] ?? 0) === ($rows[count($rows) - 1][$m] ?? 0) && $n > 1;
        if ($flat && !is_array($f)) {
            // Everyone shown has the same figure: a ranking with no first place; say how many share it.
            $list = self::join(array_map(function ($x) { return (string) $x['name']; }, array_slice($rows, 0, 5)), $lang);
            $more = max((int) ($r['tied_first'] ?? 0), count($rows)) - min(5, count($rows));
            $v = self::value($m, $rows[0][$m] ?? 0, $lang);
            $out[] = $ar ? self::name($m, $lang, true) . " $when متساوية ($v) عند $list" . ($more > 0 ? '، و' . self::n($more, self::PEOPLE, $lang) . ' غيرهم.' : '.')
                : self::cap(self::name($m, $lang), true) . " $when is the same ($v) for $list" . ($more > 0 ? " and $more more." : '.');
        } elseif (!($flat && $n > 3)) {
            $top = array_slice($rows, 0, min(3, $n));
            $list = self::join(array_map(function ($x) use ($m, $lang) { return $x['name'] . ' (' . self::value($m, $x[$m] ?? 0, $lang, true) . self::beside($m, $x, $lang) . ')'; }, $top), $lang);
            if ($n === 1 || $flat) $out[] = $list . '.';
            elseif (!is_array($f)) $out[] = $ar ? ($asc ? 'الأقل في ' : 'الأعلى في ') . self::name($m, $lang, true) . " $when: $list." : ($asc ? 'Lowest ' : 'Highest ') . self::name($m, $lang) . " $when: $list.";
            else $out[] = $ar ? ($asc ? 'الأقل: ' : 'الأكتر: ') . $list . '.' : ($asc ? 'Lowest: ' : 'Most: ') . $list . '.';
        }
        $all = count($rows) === $n;
        // How concentrated it is: the first three's share of a count, when they are not everyone.
        $sum = array_sum(array_map(function ($x) use ($m) { return (float) ($x[$m] ?? 0); }, $rows));
        if ($all && $n >= 5 && !$asc && $sum > 0 && !in_array($m, self::RATES, true)) {
            $share = (int) round(array_sum(array_map(function ($x) use ($m) { return (float) ($x[$m] ?? 0); }, array_slice($rows, 0, 3))) * 100 / $sum);
            if ($share >= 50) $out[] = $ar ? "أول ٣ عليهم $share% من إجمالي " . self::name($m, $lang, true) . '.' : "The first three account for $share% of all " . self::name($m, $lang) . '.';
        }
        // Where they are: the department with the most of them (only a condition has "them", only when there is more than one).
        if ($all && is_array($f) && $n >= 3) {
            $d = array_count_values(array_filter(array_map(function ($x) { return (string) ($x['department'] ?? ''); }, $rows), 'strlen'));
            arsort($d);
            $k = array_keys($d);
            if (count($d) >= 2 && $d[$k[0]] > $d[$k[1]] && $d[$k[0]] >= 2) $out[] = $ar ? "أكتر قسم فيه منهم: $k[0]، {$d[$k[0]]} من $n." : "The department with most of them is $k[0]: {$d[$k[0]]} of $n.";
        }
        // Late and absent at once: among the people sent only.
        $other = ['late' => 'absent', 'late_minutes' => 'absent', 'absent' => 'late'][$m] ?? '';
        if ($other !== '' && is_array($f) && $n >= 2) {
            $both = array_values(array_filter(array_slice($rows, 0, ReportQueries::MAX_ROWS), function ($x) use ($other, $m) { return ($x[$other] ?? 0) > 0 && ($x[$m] ?? 0) > 0; }));
            usort($both, function ($a, $b) use ($other) { return ($b[$other] ?? 0) <=> ($a[$other] ?? 0); });
            if ($both && count($both) < $n) $out[] = ($ar ? (count($both) === 1 ? 'واللي عنده ' : 'واللي عندهم ') . self::name($other, $lang) . ' كمان: ' : 'Also with ' . self::name($other, $lang) . ': ')
                . self::join(array_map(function ($x) use ($other, $lang) { return $x['name'] . ' (' . self::value($other, $x[$other], $lang, true) . ')'; }, array_slice($both, 0, 3)), $lang) . '.';
        }
        return $out;
    }

    /** One employee: their figures in one or two sentences. @param array<string,mixed> $r @return list<string> */
    private static function person(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $row = (array) ($r['rows'][0] ?? []);
        $who = (string) $r['scope']['employee'];
        $when = self::when($r, $lang);
        if (!$row) {
            $f = $r['filter'] ?? null;
            if (!is_array($f)) return [$ar ? "مفيش بيانات عن $who $when." : "There is nothing about $who $when."];
            return [$ar ? "$who مش من اللي الشرط بينطبق عليهم $when." : "$who does not match that $when."];
        }
        $r['totals'] = $row;
        return self::totals($r, $lang);
    }

    /** Totals of the scope (or of one person): the metric asked about, what goes with it, and the comparison. @param array<string,mixed> $r @return list<string> */
    private static function totals(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $m = (string) $r['metric'];
        $t = (array) ($r['totals'] ?? []);
        if (!isset($t[$m])) return [];
        $when = self::when($r, $lang);
        $who = (string) ($r['scope']['employee'] ?? '') !== '' ? (string) $r['scope']['employee']
            : ((string) ($r['scope']['team'] ?? '') !== '' ? (string) $r['scope']['team'] : (in_array((string) ($r['scope']['department'] ?? ''), ['', 'all'], true) ? '' : (string) $r['scope']['department']));
        if (isset($t['present'], $t['late'], $t['absent']) && $t['present'] + $t['late'] + $t['absent'] === 0) return [($who !== '' ? $who . ': ' : '') . ($ar ? "مفيش أيام حضور أو غياب متسجلة $when." : self::cap("no attendance or absence is recorded $when.", $who === ''))];   // a rate of nothing is not 0%
        $v = self::value($m, $t[$m], $lang);
        $head = $who !== '' ? $who . ': ' : '';
        if (in_array($m, self::RATES, true) || in_array($m, self::MINUTES, true)) $out = [$head . self::cap(self::name($m, $lang), $head === '' && !$ar) . " $when: $v."];
        elseif ((float) $t[$m] === 0.0) $out = [$head . ($ar ? 'مفيش ' . self::name($m, $lang) . " $when." : self::cap('no ', $head === '') . self::name($m, $lang) . " $when.")];
        else $out = [$head . "$v $when."];

        // The comparison asked for: before and now, for the metric and for what moved most.
        $ch = (array) ($r['change'] ?? []);
        if (isset($ch[$m])) $out[] = self::moved($m, $ch[$m]['from'], $ch[$m]['to'], self::label($r['compare_period'] ?? null, $lang), $lang);
        if (isset($ch['attendance_rate'])) {
            $big = WeeklySummary::headline($ch)['biggest_change'];
            if ($big !== null && $big !== $m) $out[] = self::moved($big, $ch[$big]['from'], $ch[$big]['to'], '', $lang);
        }
        // Unasked: the rate before (context), when it moved enough to matter.
        $c = (array) ($r['context'] ?? []);
        $b = (array) ($c['before'] ?? []);
        $key = $m === 'punctuality_rate' || $m === 'late' || $m === 'late_minutes' ? 'punctuality_rate' : 'attendance_rate';
        if (!$ch && isset($b[$key], $t[$key])) {
            $was = self::label($b['period'] ?? null, $lang);
            if (abs($t[$key] - $b[$key]) >= self::RATE_STEP) $out[] = self::moved($key, $b[$key], $t[$key], $was, $lang);
            else $out[] = $ar ? self::name($key, $lang) . " ({$t[$key]}%) قريبة من نسبة $was ({$b[$key]}%)." : self::cap(self::name($key, $lang), true) . " ({$t[$key]}%) is close to $was ({$b[$key]}%).";
        }
        // What goes with it.
        if (isset($t['present'], $t['late'], $t['absent'])) {
            $came = $t['present'] + $t['late'];
            $parts = [];
            foreach (['late', 'absent', 'missing_sign_out'] as $k) if ($k !== $m && ($t[$k] ?? 0) > 0) $parts[] = self::value($k, $t[$k], $lang) . ($k === 'late' && ($t['late_minutes'] ?? 0) > 0 && $m !== 'late_minutes' ? ($ar ? '، مجموعها ' : ', ') . Wording::duration((int) $t['late_minutes'], $lang, false) . ($ar ? '' : ' in all') : '');
            if ($m === 'late' && $t['late'] > 0 && ($t['late_minutes'] ?? 0) > 0) $out[] = $ar ? 'مجموع وقت التأخير ' . Wording::duration((int) $t['late_minutes'], $lang, false) . ", و{$t['punctuality_rate']}% من أيام الحضور كانت في الميعاد." : 'Time late adds up to ' . Wording::duration((int) $t['late_minutes'], $lang) . "; {$t['punctuality_rate']}% of attended days were on time.";
            elseif ($parts) $out[] = $ar ? 'في نفس الفترة: ' . self::join($parts, $lang, '؛ ') . '.' : 'In the same period: ' . self::join($parts, $lang, '; ') . '.';
            elseif ($came > 0 && $t['late'] === 0 && $t['absent'] === 0 && $m !== 'late' && $m !== 'absent') $out[] = $ar ? 'مفيش تأخير ولا غياب.' : 'No late arrivals and no absences.';
        } elseif (isset($t['leave_days'])) {
            $parts = [];
            if (($t['on_leave'] ?? 0) > 0) $parts[] = $ar ? self::n((int) $t['on_leave'], self::PEOPLE, $lang) . ' خدوا إجازات' : self::n((int) $t['on_leave'], self::PEOPLE, $lang) . ' took leave';
            foreach (['leave_days', 'pending_requests'] as $k) if ($k !== $m && ($t[$k] ?? 0) > 0) $parts[] = self::value($k, $t[$k], $lang);
            if ($parts) $out[] = self::cap(self::join($parts, $lang), !$ar) . '.';
        } elseif (isset($t['all'], $t['waiting'])) {
            $parts = [];
            foreach (['all', 'waiting', 'approved', 'rejected'] as $k) if ($k !== $m && $t[$k] > 0) $parts[] = $k === 'all' ? ($ar ? "من إجمالي {$t['all']}" : "out of {$t['all']} in all") : self::value($k, $t[$k], $lang);
            if ($parts) $out[] = self::cap(self::join($parts, $lang), !$ar) . '.';
        }
        // Where it is lowest.
        $d = $c['departments'] ?? null;
        if (is_array($d)) $out[] = $ar ? "أقل قسم في نسبة الحضور: {$d['lowest']['name']} ({$d['lowest']['attendance_rate']}%)، والأعلى: {$d['highest']['name']} ({$d['highest']['attendance_rate']}%)."
            : "The lowest attendance rate is in {$d['lowest']['name']} ({$d['lowest']['attendance_rate']}%), the highest in {$d['highest']['name']} ({$d['highest']['attendance_rate']}%).";
        $d = $c['department_down'] ?? null;   // the weekly summary only
        if (is_array($d)) $out[] = $ar ? "أكتر قسم نسبته قلّت: {$d['name']}، من {$d['before']}% لـ{$d['attendance_rate']}%." : "The biggest drop is in {$d['name']}: from {$d['before']}% to {$d['attendance_rate']}%.";
        $x = $c['lowest_day'] ?? null;
        if (is_array($x)) $out[] = $ar ? 'أقل يوم حضور: ' . Wording::day((string) $x['date'], $lang) . " ({$x['attendance_rate']}%)." : 'The lowest day was ' . Wording::day((string) $x['date'], $lang) . " ({$x['attendance_rate']}%).";
        return $out;
    }

    /** Departments, teams or kinds: the first, the last, and the first one's share of a count. @param array<string,mixed> $r @return list<string> */
    private static function groups(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $m = (string) $r['metric'];
        $rows = (array) ($r['rows'] ?? []);
        if (!$rows) return [$ar ? 'مفيش بيانات ' . self::when($r, $lang) . '.' : 'There is nothing to show ' . self::when($r, $lang) . '.'];
        $nm = function (array $x) use ($lang) { $k = (string) $x['name']; return isset(self::KINDS[$k]) ? self::KINDS[$k][$lang === 'ar' ? 1 : 0] : $k; };
        $a = $rows[0]; $z = $rows[count($rows) - 1];
        $asc = ($a[$m] ?? 0) < ($z[$m] ?? 0);
        [$hi, $lo] = $asc ? [$z, $a] : [$a, $z];
        $when = self::when($r, $lang);
        $n = self::name($m, $lang);
        if (count($rows) === 1) return [$nm($a) . ($ar ? "، $when: " : ", $when: ") . self::value($m, $a[$m] ?? 0, $lang) . '.'];
        if (($hi[$m] ?? 0) === ($lo[$m] ?? 0)) return [$ar ? "كلهم زي بعض $when: " . self::value($m, $hi[$m] ?? 0, $lang) . '.' : "All the same $when: " . self::value($m, $hi[$m] ?? 0, $lang) . '.'];
        $first = $asc ? [$lo, 'الأقل', 'Lowest'] : [$hi, 'الأعلى', 'Highest'];
        $last = $asc ? [$hi, 'الأعلى', 'highest'] : [$lo, 'الأقل', 'lowest'];
        $whole = count($rows) === (int) ($r['rows_total'] ?? 0);
        $out = [$ar ? "$first[1] في " . self::name($m, $lang, true) . " $when: " . $nm($first[0]) . ' (' . self::value($m, $first[0][$m] ?? 0, $lang) . ')' . ($whole ? "، و$last[1]: " . $nm($last[0]) . ' (' . self::value($m, $last[0][$m] ?? 0, $lang) . ')' : '') . '.'
            : "$first[2] $n $when: " . $nm($first[0]) . ' (' . self::value($m, $first[0][$m] ?? 0, $lang) . ')' . ($whole ? "; $last[2]: " . $nm($last[0]) . ' (' . self::value($m, $last[0][$m] ?? 0, $lang) . ')' : '') . '.'];
        $sum = (float) ($r['totals'][$m] ?? 0);
        // Teams can share people, so a share of the whole is said for departments and kinds only.
        if ($whole && ($r['group_by'] ?? '') !== 'team' && $sum > 0 && !in_array($m, self::RATES, true) && count($rows) >= 3) {
            $share = (int) round(($hi[$m] ?? 0) * 100 / $sum);
            if ($share >= 40 && $share <= 100) $out[] = $ar ? "نصيب " . $nm($hi) . " $share% من الإجمالي (" . self::value($m, $sum, $lang) . ').' : $nm($hi) . " alone accounts for $share% of the total (" . self::value($m, $sum, $lang) . ').';
        } elseif (isset($r['totals'][$m]) && in_array($m, self::RATES, true)) $out[] = $ar ? "$n للكل: " . self::value($m, $sum, $lang) . '.' : self::cap($n, true) . ' overall: ' . self::value($m, $sum, $lang) . '.';
        return $out;
    }

    /** Day by day: the lowest and highest day, the most absent day, and the weekday that repeats. @param array<string,mixed> $r @return list<string> */
    private static function trend(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $rows = array_values(array_filter((array) ($r['rows'] ?? []), function ($x) { return ($x['rate'] ?? null) !== null; }));
        $when = self::when($r, $lang);
        if (!$rows) return [$ar ? "مفيش أيام فيها حضور $when." : "There are no attendance days $when."];
        $lo = $hi = $rows[0];
        foreach ($rows as $x) { if ($x['rate'] < $lo['rate']) $lo = $x; if ($x['rate'] > $hi['rate']) $hi = $x; }
        if (count($rows) === 1 || $lo['rate'] === $hi['rate']) return [$ar ? "نسبة الحضور $when: {$lo['rate']}%" . (count($rows) > 1 ? ' كل يوم' : '') . '.' : "Attendance rate $when: {$lo['rate']}%" . (count($rows) > 1 ? ' every day' : '') . '.'];
        $out = [$ar ? "نسبة الحضور $when كانت بين {$lo['rate']}% و{$hi['rate']}%." : "The attendance rate $when was between {$lo['rate']}% and {$hi['rate']}%."];
        $out[] = $ar ? 'أقل يوم: ' . Wording::day((string) $lo['date'], $lang) . " ({$lo['rate']}%، " . self::value('absent', $lo['absent'], $lang) . ')، وأعلى يوم: ' . Wording::day((string) $hi['date'], $lang) . " ({$hi['rate']}%)."
            : 'Lowest: ' . Wording::day((string) $lo['date'], $lang) . " ({$lo['rate']}%, " . self::value('absent', $lo['absent'], $lang) . '); highest: ' . Wording::day((string) $hi['date'], $lang) . " ({$hi['rate']}%).";
        // A weekday that keeps coming lowest: at least three of it, and clearly under the others.
        $w = [];
        foreach ($rows as $x) { $k = (int) gmdate('w', (int) strtotime($x['date'] . ' 12:00:00 UTC')); $w[$k][] = $x; }
        $rate = [];
        foreach ($w as $k => $xs) {
            if (count($xs) < 3) continue;
            $came = array_sum(array_map(function ($x) { return $x['present'] + $x['late']; }, $xs)); $all = $came + array_sum(array_column($xs, 'absent'));
            if ($all > 0) $rate[$k] = (int) round($came * 100 / $all);
        }
        if (count($rate) >= 2) {
            asort($rate);
            $k = array_keys($rate);
            if ($rate[$k[1]] - $rate[$k[0]] >= self::RATE_STEP) {
                $day = explode(' ', Wording::day((string) $w[$k[0]][0]['date'], $lang))[0];
                $out[] = $ar ? "يوم $day هو الأقل في المجمل: {$rate[$k[0]]}%." : "{$day}s are the lowest overall: {$rate[$k[0]]}%.";
            }
        }
        $late = $rows[0];
        foreach ($rows as $x) if ($x['late'] > $late['late']) $late = $x;
        if ($late['late'] > 0 && $late['date'] !== $lo['date']) $out[] = $ar ? 'أكتر يوم فيه تأخير: ' . Wording::day((string) $late['date'], $lang) . ' (' . self::value('late', $late['late'], $lang) . ').' : 'Most late arrivals: ' . Wording::day((string) $late['date'], $lang) . " ({$late['late']}).";
        return $out;
    }

    /** One day of the schedule: who is where, in numbers. @param array<string,mixed> $r @return list<string> */
    private static function day(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $t = (array) $r['totals'];
        $when = self::when($r, $lang);
        $of = (int) ($t['people'] ?? 0);
        $m = isset(self::NAMES[(string) $r['metric']], $t[(string) $r['metric']]) && $r['metric'] !== 'office_share' ? (string) $r['metric'] : 'office';
        $pct = $m === 'office' ? " ({$t['office_share']}%)" : '';
        $out = [$ar ? "{$t[$m]} من $of " . self::name($m, $lang) . " $when$pct." : "{$t[$m]} of $of " . self::name($m, $lang) . " $when$pct."];
        $parts = [];
        foreach (['office', 'home', 'leave', 'business_trip', 'off', 'not_set'] as $k) if ($k !== $m && ($t[$k] ?? 0) > 0) $parts[] = $t[$k] . ' ' . self::name($k, $lang);
        if ($parts) $out[] = ($ar ? 'والباقي: ' : 'The rest: ') . self::join($parts, $lang) . '.';
        return $out;
    }

    /** A list: overdue requests, the people in a category, the plan against attendance, or the changes to a final week. @param array<string,mixed> $r @return list<string> */
    private static function lists(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $t = (array) ($r['totals'] ?? []);
        $rows = (array) ($r['rows'] ?? []);
        $n = (int) ($r['rows_total'] ?? 0);
        $all = count($rows) === $n;
        $when = self::when($r, $lang);
        // Who appears most: only when it is clearly one, more than once, and in the rows sent (no name leaves that was not already sent).
        $most = function (string $k) use ($rows): ?array {
            $sent = array_column(array_slice($rows, 0, ReportQueries::MAX_ROWS), $k);
            $c = array_count_values(array_filter(array_map(function ($x) use ($k) { return (string) ($x[$k] ?? ''); }, $rows), 'strlen'));
            arsort($c);
            $names = array_keys($c);
            return $names && $c[$names[0]] >= 2 && (!isset($names[1]) || $c[$names[0]] > $c[$names[1]]) && in_array((string) $names[0], $sent, true) ? [(string) $names[0], (int) $c[$names[0]]] : null;
        };
        if (isset($t['overdue'], $t['waiting_without_deadline'])) {
            $m = $r['metric'] === 'waiting' ? 'waiting' : 'overdue';
            if (!$n) return [$ar ? ($m === 'overdue' ? 'مفيش طلبات متأخرة عن ميعاد الموافقة دلوقتي.' : 'مفيش طلبات مستنية دلوقتي.') : ($m === 'overdue' ? 'No requests are overdue now.' : 'No requests are waiting now.')];
            $out = [$ar ? self::value($m, $n, $lang) . ' دلوقتي' . ($m === 'overdue' && $t['waiting'] > $n ? " من {$t['waiting']} مستنيين" : '') . '.' : self::value($m, $n, $lang) . ' now' . ($m === 'overdue' && $t['waiting'] > $n ? " of {$t['waiting']} waiting" : '') . '.'];
            $x = (array) $rows[0];
            $with = !empty($x['administrators']) ? ($ar ? 'المسؤولين' : 'the administrators') : (string) $x['approver'];
            $kind = self::KINDS[(string) $x['kind']][$ar ? 1 : 0] ?? (string) $x['kind'];
            if ($x['since'] !== '') $out[] = $ar ? "الأقدم: طلب $kind ل{$x['name']}، عند $with من " . Wording::day((string) $x['since'], $lang) . ' (' . Wording::workingHours((int) $x['hours'], $lang) . ').'
                : "Longest waiting: {$x['name']}'s $kind request, with $with since " . Wording::day((string) $x['since'], $lang) . ' (' . Wording::workingHours((int) $x['hours'], $lang) . ').';
            $top = $all ? $most('approver') : null;
            if ($top && $n > $top[1]) $out[] = $ar ? "أكتر حد عنده طلبات منهم: $top[0] ($top[1] من $n)." : "Most of them wait with $top[0] ($top[1] of $n).";
            return $out;
        }
        if (isset($t['changes'])) {
            if (!$n) return [$ar ? "مفيش تغييرات بعد قفل الأسبوع $when." : "No changes were made after the week became final $when."];
            $out = [$ar ? self::value('changes', $n, $lang) . " بعد قفل الأسبوع $when، على " . self::n((int) $t['people'], self::PEOPLE, $lang) . '.' : self::value('changes', $n, $lang) . " after the week became final $when, for " . self::n((int) $t['people'], self::PEOPLE, $lang) . '.'];
            if ($t['by_requests'] > 0 && $t['by_edits'] > 0) $out[] = $ar ? "{$t['by_requests']} عن طريق طلبات و{$t['by_edits']} تعديل مباشر." : "{$t['by_requests']} by requests and {$t['by_edits']} by direct edits.";
            else $out[] = $t['by_edits'] > 0 ? ($ar ? 'كلها تعديل مباشر.' : 'All by direct edits.') : ($ar ? 'كلها عن طريق طلبات.' : 'All by requests.');
            $top = $all ? $most('name') : null;
            if ($top && $n > $top[1]) $out[] = $ar ? "أكتر حد جدوله اتغير: $top[0] ($top[1])." : "Most changed: $top[0] ($top[1]).";
            return $out;
        }
        if (isset($r['category'])) {
            $c = self::name((string) $r['category'], $lang);
            if (!$n) return [$ar ? "مفيش حد $c $when." : "Nobody is $c $when."];
            $of = (int) ($t['people'] ?? 0);
            $out = [$ar ? self::n($n, self::PEOPLE, $lang) . ($of > $n ? " من $of" : '') . " $c $when." : ($of > $n ? "$n of $of employees" : self::n($n, self::PEOPLE, $lang)) . ($n === 1 ? ' is' : ' are') . " $c $when."];
            $top = $all ? $most('department') : null;
            if ($top && $n > $top[1]) $out[] = $ar ? "أكترهم من $top[0] ($top[1])." : "Most are from $top[0] ($top[1]).";
            return $out;
        }
        // The plan against attendance: the metric asked about, then who and which day repeat.
        $m = (string) $r['metric'];
        if (!isset($t[$m])) return [];
        $out = [(float) $t[$m] === 0.0 ? ($ar ? 'مفيش ' . self::name($m, $lang) . " $when." : 'No ' . self::name($m, $lang) . " $when.") : self::value($m, $t[$m], $lang) . " $when."];
        $top = $all ? $most('name') : null;
        if ($top && $n > $top[1]) $out[] = $ar ? "أكتر حد متكرر: $top[0] ($top[1])." : "Most often: $top[0] ($top[1]).";
        $d = $all ? $most('date') : null;
        if ($d && $n > $d[1]) $out[] = $ar ? 'أكتر يوم: ' . Wording::day($d[0], $lang) . " ($d[1])." : 'Most on ' . Wording::day($d[0], $lang) . " ($d[1]).";
        return $out;
    }

    // ------------------------------------------------------------------ words

    /** A count with its noun: "3 late arrivals" / "3 مرات تأخير" (1 and 2 in words in Arabic). @param array<int,string> $w */
    private static function n(int $n, array $w, string $lang): string
    {
        if ($lang !== 'ar') return $n . ' ' . ($n === 1 ? $w[0] : $w[1]);
        if ($n === 1) return $w[2];
        if ($n === 2) return $w[3];
        $r = $n % 100;
        return $n . ' ' . ($n === 0 || $r < 3 || $r > 10 ? $w[5] : $w[4]);
    }

    /** A metric's value, with its unit or noun. @param int|float|null $v */
    private static function value(string $m, $v, string $lang, bool $short = false): string
    {
        if ($v === null) return '–';
        if (in_array($m, self::RATES, true)) return round((float) $v, 1) . '%';
        if (in_array($m, self::MINUTES, true)) return Wording::duration((int) $v, $lang, false);
        $w = $short ? (self::SHORT[$m] ?? self::COUNTED[$m] ?? null) : (self::COUNTED[$m] ?? null);
        return $w ? self::n((int) $v, $w, $lang) : (string) $v;
    }

    /** What sits beside a person's number: the time late beside the times, the times beside the time. @param array<string,mixed> $row */
    private static function beside(string $m, array $row, string $lang): string
    {
        $other = ['late' => 'late_minutes', 'late_minutes' => 'late'][$m] ?? '';
        return $other !== '' && ($row[$other] ?? 0) > 0 && ($row[$m] ?? 0) > 0 ? ($lang === 'ar' ? '، ' : ', ') . self::value($other, $row[$other], $lang, true) : '';
    }

    private static function name(string $m, string $lang, bool $definite = false): string
    {
        $n = self::NAMES[$m][$lang === 'ar' ? 1 : 0] ?? $m;
        if ($definite && $lang === 'ar') return ['late' => 'التأخير', 'absent' => 'الغياب', 'present' => 'الحضور في الميعاد', 'missing_sign_out' => 'عدم تسجيل الانصراف', 'leave_days' => 'أيام الإجازات', 'all' => 'الطلبات',
            'approved_requests' => 'طلبات الإجازة المتوافق عليها', 'pending_requests' => 'طلبات الإجازة المستنية', 'waiting' => 'الطلبات المستنية', 'approved' => 'الطلبات المتوافق عليها', 'rejected' => 'الطلبات المرفوضة',
            'withdrawn' => 'الطلبات المسحوبة', 'cancelled' => 'الطلبات الملغية', 'office_days' => 'أيام المكتب', 'home_days' => 'أيام الشغل من البيت', 'off_days' => 'أيام الراحة'][$m] ?? $n;
        return $n;
    }

    /** "had more than 3 late arrivals" / "عندهم أكتر من 3 مرات تأخير". @return array{one:string,many:string,none:string} */
    private static function condition(string $m, string $op, int $v, string $lang): array
    {
        $rate = in_array($m, self::RATES, true);
        $none = ($op === 'eq' && $v === 0) || ($op === 'lt' && $v === 1) || ($op === 'lte' && $v === 0);
        $any = ($op === 'gt' && $v === 0) || ($op === 'gte' && $v === 1);
        $vb = self::VERBS[$m] ?? null;
        if ($lang === 'ar') {
            $cmp = ['gt' => 'أكتر من ', 'gte' => 'على الأقل ', 'lt' => 'أقل من ', 'lte' => 'بالكتير ', 'eq' => ''][$op] ?? '';
            $nm = self::NAMES[$m][1];
            if ($rate) return ['one' => "$nm عنده $cmp$v%", 'many' => "$nm عندهم $cmp$v%", 'none' => "مفيش حد $nm عنده $cmp$v%"];
            if ($vb) {
                if ($any) return ['one' => $vb[2], 'many' => $vb[3], 'none' => "محدش $vb[2]"];
                if ($none) return ['one' => $vb[4], 'many' => $vb[5], 'none' => "مفيش حد $vb[4]"];
                $q = $cmp . self::value($m, $v, $lang, true);
                return ['one' => "$vb[2] $q", 'many' => "$vb[3] $q", 'none' => "محدش $vb[2] $q"];
            }
            if ($any) return ['one' => "عنده $nm", 'many' => "عندهم $nm", 'none' => "محدش عنده $nm"];
            if ($none) return ['one' => "ماعندوش $nm", 'many' => "ماعندهمش $nm", 'none' => "مفيش حد ماعندوش $nm"];
            $q = $cmp . self::value($m, $v, $lang);
            return ['one' => "عنده $q", 'many' => "عندهم $q", 'none' => "محدش عنده $q"];
        }
        if ($vb) {
            $q = $any ? $vb[0] : ($none ? "never $vb[0]" : "$vb[0] " . (['gt' => 'more than ', 'gte' => 'at least ', 'lt' => 'fewer than ', 'lte' => 'at most ', 'eq' => 'exactly '][$op] ?? '') . self::value($m, $v, $lang, true));
            return ['one' => "was $q", 'many' => "were $q", 'none' => "was $q"];
        }
        $nm = self::NAMES[$m][0];
        if ($rate) $x = "had an $nm " . (['gt' => 'above ', 'gte' => 'of at least ', 'lt' => 'below ', 'lte' => 'of at most ', 'eq' => 'of '][$op] ?? 'of ') . "$v%";
        elseif ($any) $x = "had $nm";
        elseif ($none) $x = "had no $nm";
        else $x = 'had ' . (['gt' => 'more than ', 'gte' => 'at least ', 'lt' => 'fewer than ', 'lte' => 'at most ', 'eq' => 'exactly '][$op] ?? '') . self::value($m, $v, $lang);
        if ($rate && $m === 'punctuality_rate') $x = str_replace('had an ', 'had a ', $x);
        return ['one' => $x, 'many' => $x, 'none' => $x];
    }

    /** "Attendance rate went down from 94% to 91% (from 1–10 November 2026)." @param int|float $from @param int|float $to */
    private static function moved(string $m, $from, $to, string $was, string $lang): string
    {
        $f = self::value($m, $from, $lang); $t = self::value($m, $to, $lang);
        $n = self::name($m, $lang, true);
        if ($lang === 'ar') {
            $w = $was !== '' ? " مقارنة بـ$was" : '';
            $he = in_array($m, ['late', 'absent', 'present', 'late_minutes', 'early_minutes', 'missing_sign_out'], true);
            if ($from == $to) return $n . ($he ? ' زي ما هو' : ' زي ما هي') . "$w: $t.";
            return $n . ($to > $from ? ($he ? ' زاد' : ' زادت') : ($he ? ' قلّ' : ' قلّت')) . ' من ' . self::value($m, $from, $lang, true) . ' لـ' . self::value($m, $to, $lang, true) . "$w.";
        }
        $w = $was !== '' ? " compared with $was" : '';
        if ($from == $to) return self::cap($n, true) . ": no change$w ($t).";
        return self::cap($n, true) . ' went ' . ($to > $from ? 'up' : 'down') . " from $f to $t$w.";
    }

    /** @param mixed $p */
    private static function label($p, string $lang): string
    {
        return is_array($p) && !empty($p['start']) ? Wording::digits(Wording::period((string) $p['start'], (string) $p['end'], $lang), $lang) : ($lang === 'ar' ? 'الفترة اللي قبلها' : 'the period before');
    }

    /** "in 1–10 December 2026" / "في الفترة 1–10 ديسمبر 2026"; a single day: "on …" / "يوم …". @param array<string,mixed> $r */
    private static function when(array $r, string $lang): string
    {
        $s = (string) ($r['period']['start'] ?? ''); $e = (string) ($r['period']['end'] ?? '');
        if ($s === '') return '';
        $p = Wording::period($s, $e, $lang);
        if ($lang === 'ar') return ($s === $e ? 'يوم ' : 'في الفترة ') . $p;
        return ($s === $e ? 'on ' : 'in ') . $p;
    }

    /** @param list<string> $a */
    private static function join(array $a, string $lang, string $sep = ''): string
    {
        return implode($sep !== '' ? $sep : ($lang === 'ar' ? '، ' : ', '), $a);
    }

    private static function cap(string $s, bool $on): string
    {
        return $on ? mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1) : $s;
    }
}
