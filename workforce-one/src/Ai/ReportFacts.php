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
    private const RATES = ['attendance_rate', 'punctuality_rate', 'commitment_rate', 'rate', 'office_share'];
    private const MINUTES = ['late_minutes', 'early_minutes', 'worked_minutes'];

    /** What a count of a metric is called: [en one, en many, ar one, ar two, ar 3-10, ar 11+]. */
    private const COUNTED = [
        'present' => ['on-time day', 'on-time days', 'يوم حضور في الميعاد', 'يومين حضور في الميعاد', 'أيام حضور في الميعاد', 'يوم حضور في الميعاد'],
        'attended' => ['day attended', 'days attended', 'يوم حضور واحد', 'يومين حضور', 'أيام حضور', 'يوم حضور'],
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
        'present' => ['day', 'days', 'يوم واحد', 'يومين', 'أيام', 'يوم'], 'attended' => ['day', 'days', 'يوم واحد', 'يومين', 'أيام', 'يوم'],
    ];
    /** Late and absent have verbs, which read better than "had …": [en was, en were, ar he, ar they, ar he did not, ar they did not]. */
    private const VERBS = ['late' => ['late', 'late', 'اتأخر', 'اتأخروا', 'ماتأخرش', 'ماتأخروش'], 'absent' => ['absent', 'absent', 'غاب', 'غابوا', 'ماغابش', 'ماغابوش'],
        'late_minutes_any' => ['late', 'late', 'اتأخر', 'اتأخروا', 'ماتأخرش', 'ماتأخروش'], 'early_minutes_any' => ['leaving early', 'leaving early', 'انصرف بدري', 'انصرفوا بدري', 'ماانصرفش بدري', 'ماانصرفوش بدري'],
        'attended' => ['at work', 'at work', 'حضر', 'حضروا', 'ماحضرش', 'ماحضروش'], 'worked_minutes_any' => ['at work', 'at work', 'حضر', 'حضروا', 'ماحضرش', 'ماحضروش']];
    private const DAYS = ['day', 'days', 'يوم', 'يومين', 'أيام', 'يوم'];
    private const GROUPS = ['department' => ['department', 'departments', 'قسم واحد', 'قسمين', 'أقسام', 'قسم'], 'team' => ['team', 'teams', 'فريق واحد', 'فريقين', 'فرق', 'فريق'], 'kind' => ['kind', 'kinds', 'نوع واحد', 'نوعين', 'أنواع', 'نوع']];
    private const PEOPLE = ['employee', 'employees', 'موظف واحد', 'موظفين اتنين', 'موظفين', 'موظف'];

    /** What a metric is called on its own (after "had …" / "عندهم …"). [en, ar] */
    private const NAMES = [
        'attendance_rate' => ['attendance rate', 'نسبة الحضور'], 'rate' => ['attendance rate', 'نسبة الحضور'], 'punctuality_rate' => ['punctuality rate', 'نسبة الالتزام بالميعاد'], 'commitment_rate' => ['commitment rate', 'نسبة الالتزام'],
        'office_share' => ['share in the office', 'نسبة الموجودين في المكتب'], 'late_minutes' => ['time late', 'وقت التأخير'], 'early_minutes' => ['early leave time', 'وقت الانصراف البدري'],
        'worked_minutes' => ['time worked', 'وقت الشغل'], 'attended' => ['days attended', 'أيام حضور'],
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
     * The sentences, the answer first; [] when the result has nothing to say. The first one names what the question was narrowed to
     * (one person, a department, a team, one kind of request), so it is never read as being about everyone.
     * @param array<string,mixed> $res air_run()'s result (rows as shown; optional: people = in scope, context = scopeContext(),
     *        sort, tied_first = how many share the first figure, all_expected_on_time)
     * @return list<string>
     */
    public static function build(array $res, string $lang): array
    {
        $kind = (string) ($res['kind'] ?? 'totals');
        $person = (string) ($res['scope']['employee'] ?? '') !== '';
        $named = false;   // totals() and person() name the scope themselves
        if (isset($res['totals']['office_share']) && $person) { $out = self::personDay($res, $lang); $named = true; }
        elseif ($kind === 'people' && $person) { $out = self::person($res, $lang); $named = true; }
        elseif ($kind === 'people') $out = self::people($res, $lang);
        elseif ($kind === 'groups') $out = self::groups($res, $lang);
        elseif ($kind === 'trend') $out = self::trend($res, $lang);
        elseif ($kind === 'list') $out = self::lists($res, $lang);
        elseif (isset($res['totals']['office_share'])) $out = self::day($res, $lang);
        else { $out = self::totals($res, $lang); $named = true; }
        if (!$named && $out && $out[0] !== '') $out[0] = self::scope($res, $lang) . $out[0];
        $keep = self::namesWithDigits($res);
        return array_values(array_filter(array_map(function ($x) use ($lang, $keep) { return $lang === 'ar' ? self::arabic((string) $x, $keep) : (string) $x; }, $out), function ($x) { return $x !== ''; }));
    }

    /** "Sales: " / "Ali Zaki, overtime: ", or '' for everyone. @param array<string,mixed> $r */
    private static function scope(array $r, string $lang): string
    {
        $s = (array) ($r['scope'] ?? []);
        $who = [];
        foreach (['employee', 'team', 'department'] as $k) {
            if (in_array((string) ($s[$k] ?? ''), ['', 'all'], true)) continue;
            $who[] = (string) $s[$k];
            break;
        }
        $kinds = (array) ($r['kinds'] ?? []);
        if (count($kinds) === 1) $who[] = self::KINDS[(string) reset($kinds)][$lang === 'ar' ? 1 : 0] ?? '';
        $who = array_filter($who, 'strlen');
        return $who ? implode($lang === 'ar' ? '، ' : ', ', $who) . ': ' : '';
    }

    /** The names in the result that have a digit ("Team 2"): written as they are, also in Arabic. @param array<string,mixed> $r @return list<string> */
    private static function namesWithDigits(array $r): array
    {
        $o = [];
        $add = function ($v) use (&$o) { if (is_string($v) && preg_match('/[0-9%]/', $v)) $o[$v] = true; };
        foreach ((array) ($r['scope'] ?? []) as $v) $add($v);
        foreach ((array) ($r['rows'] ?? []) as $x) foreach (['name', 'department', 'approver', 'by'] as $k) $add($x[$k] ?? null);
        foreach ((array) ($r['context']['departments'] ?? []) as $x) $add($x['name'] ?? null);
        $add($r['context']['department_down']['name'] ?? null);
        $names = array_map('strval', array_keys($o));
        usort($names, function ($a, $b) { return strlen($b) <=> strlen($a); });
        return $names;
    }

    /** Arabic-Indic digits and percent sign, the names left alone. @param list<string> $names */
    private static function arabic(string $x, array $names): string
    {
        $re = '/' . implode('|', array_merge(array_map(function ($n) { return preg_quote($n, '/'); }, $names), ['[0-9%]'])) . '/u';
        return (string) preg_replace_callback($re, function ($m) { return strlen($m[0]) > 1 ? $m[0] : ($m[0] === '%' ? '٪' : Wording::digits($m[0], 'ar')); }, $x);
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
        return self::build(['kind' => 'totals', 'metric' => 'attendance_rate', 'period' => $stats['week'], 'compare_period' => $stats['previous_week'], 'totals' => $a['cur'], 'previous' => $a['prev'], 'change' => $a['change'],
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
     * What a question about totals is set against, from the days already computed for it: the lowest and highest department and the
     * day with the lowest rate. Only groups with MIN_GROUP people who had a day to attend, and only when one stands alone (a tie
     * has no lowest). Rates only: no names of people.
     * @param array<string,array{people:int,rate:int}> $departments name => people with a rated day, their rate
     * @param array<string,array{present:int,late:int,absent:int,rate:?int}> $days Trend::daily() @return array<string,mixed>
     */
    public static function scopeContext(array $departments, array $days): array
    {
        $out = [];
        $rate = [];
        foreach ($departments as $n => $x) if ($x['people'] >= self::MIN_GROUP) $rate[(string) $n] = (int) $x['rate'];
        if (count($rate) >= 2 && min($rate) < max($rate)) {
            $low = array_keys($rate, min($rate), true); $high = array_keys($rate, max($rate), true);
            if (count($low) === 1) {
                $out['departments'] = ['lowest' => ['name' => (string) $low[0], 'attendance_rate' => min($rate)]];
                if (count($high) === 1) $out['departments']['highest'] = ['name' => (string) $high[0], 'attendance_rate' => max($rate)];
            }
        }
        $x = [];
        foreach ($days as $date => $t) if ($t['rate'] !== null && $t['present'] + $t['late'] + $t['absent'] >= self::MIN_GROUP) $x[(string) $date] = (int) $t['rate'];
        if (count($x) >= 3 && min($x) < max($x)) {
            $low = array_keys($x, min($x), true);
            if (count($low) === 1) $out['lowest_day'] = ['date' => (string) $low[0], 'attendance_rate' => min($x)];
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
        $isRate = in_array($m, self::RATES, true);
        $out = [];
        if (!empty($r['_ranking'])) {
            // "Who was late the most?" (3.31.211): who is first, not how many were late.
            if (!$rows) return [self::noneRanked($r, $lang)];
            $f = null;
        }
        if (is_array($f)) {
            $has = !empty($r['all_expected_on_time']) ? self::everyDay($lang) : self::condition($m, (string) $f['op'], (int) $f['value'], $lang);
            if ($n === 0) return [$ar ? $has['none'] . " $when." : "Nobody $has[one] $when."];
            $who = self::n($n, self::PEOPLE, $lang);
            $total = $of > $n ? ($ar ? " من $of" : " of $of") : '';
            $out[] = $ar ? $who . $total . ' ' . ($n === 1 ? $has['one'] : $has['many']) . " $when."
                : ($total !== '' ? "$n$total employees" : $who) . ' ' . ($n === 1 ? $has['one'] : $has['many']) . " $when.";
        }
        if (!$rows) return $out ?: [$ar ? "مفيش بيانات $when." : "There is nothing to show $when."];
        $at = function (array $x) use ($m) { return $x[$m] ?? 0; };
        $first = $at($rows[0]);
        $last = $at($rows[count($rows) - 1]);
        $asc = isset($r['sort']) ? $r['sort'] === 'asc' : $first < $last;
        // A ranking counts its own first ones, as the card does: the same commitment rate over more days comes first (3.32.0).
        $tied = !empty($r['_ranking']) && isset($r['_ties']) ? (int) $r['_ties'] : max((int) ($r['tied_first'] ?? 0), count(array_filter($rows, function ($x) use ($at, $first) { return $at($x) == $first; })));
        $names = function (array $xs): array { return array_map(function ($x) { return (string) $x['name']; }, $xs); };
        $lead = function (bool $filtered) use ($asc, $isRate, $m, $lang, $ar, $when): string {
            if ($filtered) return $ar ? ($asc ? 'الأقل' : ($isRate ? 'الأعلى' : 'الأكتر')) : ($asc ? 'Lowest' : ($isRate ? 'Highest' : 'Most'));
            return $ar ? ($asc ? 'الأقل في ' : 'الأعلى في ') . self::name($m, $lang, true) . " $when" : ($asc ? 'Lowest ' : 'Highest ') . self::name($m, $lang, true) . " $when";
        };
        if (!is_array($f) && !$isRate && !$asc && (float) $first === 0.0) {
            // A ranking of nothing: nobody has any.
            $c = self::condition($m, 'gt', 0, $lang);
            return [$ar ? $c['none'] . " $when." : "Nobody $c[one] $when."];
        }
        if (is_array($f) && ($f['op'] === 'eq' || !empty($r['all_expected_on_time']))) {
            // Everyone has the figure that was asked for: the names, when they are few.
            if ($n <= 3) $out[] = self::join($names($rows), $lang) . '.';
        } elseif ($tied > 3) {
            // Many share the first place: say so, never three of them as if they led.
            $v = self::value($m, $first, $lang, true);
            $some = self::join($names(array_slice($rows, 0, min(3, count($rows)))), $lang);
            $out[] = $lead(is_array($f)) . ($ar ? ": {$v}، عند " . self::n($tied, self::PEOPLE, $lang) . "، منهم $some." : ": $v, shared by $tied employees, among them $some.");
        } else {
            $top = array_slice($rows, 0, 3);
            $list = self::join(array_map(function ($x) use ($m, $at, $lang) { return $x['name'] . ' (' . self::value($m, $at($x), $lang, true) . self::beside($m, $x, $lang) . ')'; }, $top), $lang);
            $more = isset($rows[3]) && $at($rows[3]) == $at($rows[2]) ? ($ar ? '، وغيرهم بنفس الرقم الأخير' : ', and others with the last figure') : '';
            if (count($rows) === 1 && $tied > 1) $more = $ar ? '، ومعاه ' . self::n($tied - 1, self::PEOPLE, $lang) . ' بنفس الرقم' : ', and ' . ($tied - 1) . ' more with the same';
            $out[] = ($n === 1 ? '' : $lead(is_array($f)) . ': ') . $list . $more . '.';
        }
        $all = count($rows) === $n;
        // How concentrated it is: the first three's share of everyone's total.
        $sum = (float) ($r['totals'][$m] ?? 0);
        if ($n >= 5 && count($rows) >= 3 && !$asc && $tied <= 3 && $sum > 0 && !$isRate) {
            $three = array_sum(array_map(function ($x) use ($at) { return (float) $at($x); }, array_slice($rows, 0, 3)));
            $share = (int) round($three * 100 / $sum);
            if ($share >= 50 && $share <= 100) $out[] = $ar ? "أول 3 عليهم $share% من إجمالي " . self::name($m, $lang, true) . '.' : "The first three account for $share% of all " . self::name($m, $lang) . '.';
        }
        // Where they are: the department with the largest number of them (only a condition has "them").
        if ($all && is_array($f) && $n >= 3) {
            $d = self::largest($rows, function ($x) { return (string) ($x['department'] ?? ''); });
            if ($d && $d[1] < $n) $out[] = $ar ? "أكتر قسم فيه منهم: $d[0]، $d[1] من $n." : "The department with the largest number of them is $d[0]: $d[1] of $n.";
        }
        // Late and absent at once: among the people sent only, and only when all of them were.
        $other = ['late' => 'absent', 'late_minutes' => 'absent', 'absent' => 'late'][$m] ?? '';
        if ($other !== '' && is_array($f) && $n >= 2 && $n <= ReportQueries::MAX_ROWS && $all) {
            $both = array_values(array_filter($rows, function ($x) use ($other, $at) { return ($x[$other] ?? 0) > 0 && $at($x) > 0; }));
            usort($both, function ($a, $b) use ($other) { return ($b[$other] ?? 0) <=> ($a[$other] ?? 0); });
            if ($both && count($both) < $n) {
                $rest = count($both) - 3;
                $out[] = ($ar ? (count($both) === 1 ? 'واللي عنده ' : 'واللي عندهم ') . self::name($other, $lang) . ' كمان: ' : 'Also with ' . self::name($other, $lang) . ': ')
                    . self::join(array_map(function ($x) use ($other, $lang) { return $x['name'] . ' (' . self::value($other, $x[$other], $lang, true) . ')'; }, array_slice($both, 0, 3)), $lang)
                    . ($rest > 0 ? ($ar ? '، و' . self::n($rest, self::PEOPLE, $lang) . ' كمان' : ", and $rest more") : '') . '.';
            }
        }
        return $out;
    }

    /** The one value that appears most, with how often: only when it is alone at the top, more than once, and not empty. @param list<array<string,mixed>> $rows @return array{0:string,1:int}|null */
    private static function largest(array $rows, callable $key): ?array
    {
        $c = [];
        foreach ($rows as $x) { $k = (string) $key($x); $c[$k] = ($c[$k] ?? 0) + 1; }
        if (!$c) return null;
        $top = array_keys($c, max($c), true);
        return count($top) === 1 && (string) $top[0] !== '' && max($c) >= 2 ? [(string) $top[0], (int) max($c)] : null;
    }

    /** "Who came on time every working day?" @return array{one:string,many:string,none:string} */
    private static function everyDay(string $lang): array
    {
        if ($lang === 'ar') return ['one' => 'حضر في ميعاده كل أيام الشغل', 'many' => 'حضروا في ميعادهم كل أيام الشغل', 'none' => 'محدش حضر في ميعاده كل أيام الشغل'];
        return ['one' => 'was on time on every working day', 'many' => 'were on time on every working day', 'none' => 'was on time on every working day'];
    }

    /** One employee on one day of the schedule. @param array<string,mixed> $r @return list<string> */
    private static function personDay(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $one = ['office' => ['in the office', 'في المكتب'], 'home' => ['working from home', 'شغل من البيت'], 'leave' => ['on leave', 'إجازة'], 'business_trip' => ['on a business trip', 'مأمورية'],
            'off' => ['off', 'راحة'], 'not_set' => ['not planned yet', 'لسه من غير خطة']];
        $is = $ar ? 'نوع يوم تاني في الجدول' : 'another kind of day in the schedule';
        foreach ($one as $k => $w) {
            if (($r['totals'][$k] ?? 0) <= 0) continue;
            $is = $w[$ar ? 1 : 0];
            break;
        }
        return [$r['scope']['employee'] . ' ' . self::when($r, $lang) . ": $is."];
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
        $head = self::scope($r, $lang);
        if (isset($t['present'], $t['late'], $t['absent']) && $t['present'] + $t['late'] + $t['absent'] === 0) return [$head . ($ar ? "مفيش أيام حضور أو غياب متسجلة $when." : self::cap("no attendance or absence is recorded $when.", $head === ''))];   // a rate of nothing is not 0%
        if ($m === 'punctuality_rate' && isset($t['present'], $t['late']) && $t['present'] + $t['late'] === 0) return [$head . ($ar ? "مفيش أيام حضور {$when}، فمفيش نسبة التزام بالميعاد." : self::cap("no attended days $when, so there is no punctuality rate.", $head === ''))];
        $v = self::value($m, $t[$m], $lang);
        if (in_array($m, self::RATES, true) || in_array($m, self::MINUTES, true)) $out = [$head . self::cap(self::name($m, $lang), $head === '' && !$ar) . " $when: $v."];
        elseif ((float) $t[$m] === 0.0) $out = [$head . ($ar ? 'مفيش ' . self::name($m, $lang) . " $when." : self::cap('no ', $head === '') . self::name($m, $lang) . " $when.")];
        else $out = [$head . "$v $when."];

        // The comparison asked for: before and now, for the metric and for what moved most.
        $ch = (array) ($r['change'] ?? []);
        $pv = (array) ($r['previous'] ?? []);
        if ($ch && isset($pv['present'], $pv['late'], $pv['absent']) && $pv['present'] + $pv['late'] + $pv['absent'] === 0) {
            $out[] = $ar ? 'مفيش حضور متسجل في ' . self::label($r['compare_period'] ?? null, $lang) . ' نقارن بيه.' : 'Nothing is recorded in ' . self::label($r['compare_period'] ?? null, $lang) . ' to compare with.';
            $ch = [];
        }
        if (isset($ch[$m])) $out[] = self::moved($m, $ch[$m]['from'], $ch[$m]['to'], self::label($r['compare_period'] ?? null, $lang), $lang);
        if (isset($ch['attendance_rate'])) {
            $big = WeeklySummary::headline($ch)['biggest_change'];
            if ($big !== null && $big !== $m) $out[] = self::moved($big, $ch[$big]['from'], $ch[$big]['to'], '', $lang);
        }
        // Unasked: the rate before (context), when it moved enough to matter.
        $c = (array) ($r['context'] ?? []);
        $b = (array) ($c['before'] ?? []);
        $key = $m === 'commitment_rate' && isset($b[$m]) ? $m : ($m === 'punctuality_rate' || $m === 'late' || $m === 'late_minutes' ? 'punctuality_rate' : 'attendance_rate');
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
            if (($t['on_leave'] ?? 0) > 0 && ($r['scope']['employee'] ?? '') === '') $parts[] = $ar ? self::n((int) $t['on_leave'], self::PEOPLE, $lang) . ((int) $t['on_leave'] === 1 ? ' خد إجازة' : ' خدوا إجازات') : self::n((int) $t['on_leave'], self::PEOPLE, $lang) . ' took leave';
            foreach (['leave_days', 'pending_requests'] as $k) if ($k !== $m && ($t[$k] ?? 0) > 0) $parts[] = self::value($k, $t[$k], $lang);
            if ($parts) $out[] = self::cap(self::join($parts, $lang), !$ar) . '.';
        } elseif (isset($t['all'], $t['waiting'])) {
            $parts = [];
            foreach (['all', 'waiting', 'approved', 'rejected'] as $k) if ($k !== $m && $t[$k] > 0) $parts[] = $k === 'all' ? ($ar ? "من إجمالي {$t['all']}" : "out of {$t['all']} in all") : self::value($k, $t[$k], $lang);
            if ($parts) $out[] = self::cap(self::join($parts, $lang), !$ar) . '.';
        }
        // Where it is lowest.
        $d = $c['departments'] ?? null;
        if (is_array($d)) {
            $hi = $d['highest'] ?? null;
            $out[] = $ar ? "أقل قسم في نسبة الحضور: {$d['lowest']['name']} ({$d['lowest']['attendance_rate']}%)" . ($hi ? "، والأعلى: {$hi['name']} ({$hi['attendance_rate']}%)." : '.')
                : "The lowest attendance rate is in {$d['lowest']['name']} ({$d['lowest']['attendance_rate']}%)" . ($hi ? ", the highest in {$hi['name']} ({$hi['attendance_rate']}%)." : '.');
        }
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
        $when = self::when($r, $lang);
        $f = empty($r['_ranking']) ? ($r['filter'] ?? null) : null;
        if (is_array($f)) return self::matchingGroups($r, $f, $lang);
        if (!$rows) return [self::noneRanked($r, $lang)];
        $nm = function (array $x) use ($ar) { $k = (string) $x['name']; return isset(self::KINDS[$k]) ? self::KINDS[$k][$ar ? 1 : 0] : $k; };
        $at = function (array $x) use ($m) { return $x[$m] ?? 0; };
        $v = array_map($at, $rows);
        $whole = count($rows) === (int) ($r['rows_total'] ?? 0);
        $n = self::name($m, $lang, true);
        if (count($rows) === 1 && $whole) return [$nm($rows[0]) . ($ar ? "، $n $when: " : ", $n $when: ") . self::value($m, $v[0], $lang) . '.'];
        if ($whole && min($v) == max($v)) return [$ar ? "كلهم زي بعض في $n $when: " . self::value($m, $v[0], $lang) . '.' : self::cap($n, true) . " $when: all the same, " . self::value($m, $v[0], $lang) . '.'];
        // The names that share a figure: up to three, else how many.
        $who = function ($x) use ($rows, $at, $nm, $lang, $ar): string {
            $t = array_values(array_filter($rows, function ($y) use ($at, $x) { return $at($y) == $x; }));
            return self::join(array_map($nm, array_slice($t, 0, 3)), $lang) . (count($t) > 3 ? ($ar ? ' وغيرهم' : ' and others') : '');
        };
        $asc = isset($r['sort']) ? $r['sort'] === 'asc' : $v[0] < $v[count($v) - 1];
        $a = $v[0]; $z = $v[count($v) - 1];
        // The first ones of a ranking, as the card names them (the same commitment rate over more days comes first).
        $ties = !empty($r['_ranking']) ? (int) ($r['_ties'] ?? 0) : 0;
        $top = $ties > 0 ? self::join(array_map($nm, array_slice($rows, 0, min($ties, 3))), $lang) . ($ties > 3 ? ($ar ? ' وغيرهم' : ' and others') : '') : $who($a);
        $out = [$ar ? ($asc ? 'الأقل' : 'الأعلى') . " في $n $when: " . $top . ' (' . self::value($m, $a, $lang) . ')' . ($whole ? '، و' . ($asc ? 'الأعلى' : 'الأقل') . ': ' . $who($z) . ' (' . self::value($m, $z, $lang) . ')' : '') . '.'
            : ($asc ? 'Lowest ' : 'Highest ') . "$n $when: " . $top . ' (' . self::value($m, $a, $lang) . ')' . ($whole ? '; ' . ($asc ? 'highest' : 'lowest') . ': ' . $who($z) . ' (' . self::value($m, $z, $lang) . ')' : '') . '.'];
        $sum = (float) ($r['totals'][$m] ?? 0);
        $rate = in_array($m, self::RATES, true);
        // Teams can share people, so a share of the whole is said for departments and kinds only.
        if ($whole && ($r['group_by'] ?? '') !== 'team' && $sum > 0 && !$rate && count($rows) >= 3 && count(array_keys($v, max($v))) === 1) {
            $share = (int) round(max($v) * 100 / $sum);
            $hi = $rows[(int) array_search(max($v), $v)];
            if ($share >= 40 && $share <= 100) $out[] = $ar ? 'نصيب ' . $nm($hi) . " $share% من الإجمالي (" . self::value($m, $sum, $lang) . ').' : $nm($hi) . " accounts for $share% of the total (" . self::value($m, $sum, $lang) . ').';
        } elseif ($rate && isset($r['totals'][$m])) $out[] = $ar ? "$n للكل: " . self::value($m, $sum, $lang) . '.' : self::cap($n, true) . ' overall: ' . self::value($m, $sum, $lang) . '.';
        return $out;
    }

    /** A ranking with nobody in it: nobody has any, everybody is committed, or there is nothing at all (3.31.212). @param array<string,mixed> $r */
    private static function noneRanked(array $r, string $lang): string
    {
        $ar = $lang === 'ar';
        $when = self::when($r, $lang);
        $t = (array) ($r['totals'] ?? []);
        $some = !isset($t['present'], $t['late'], $t['absent']) || $t['present'] + $t['late'] + $t['absent'] > 0;
        if ($some && $r['metric'] === 'commitment_rate' && ($r['kind'] ?? '') === 'people' && ($r['sort'] ?? '') === 'asc') return $ar ? "مفيش نسبة التزام أقل من 100% $when." : "Nobody had a commitment rate below 100% $when.";
        if ($some && is_array($r['filter'] ?? null)) {
            $c = self::condition((string) $r['metric'], (string) $r['filter']['op'], (int) $r['filter']['value'], $lang);
            return $ar ? "$c[none] $when." : "Nobody $c[none] $when.";
        }
        return $ar ? "مفيش بيانات $when." : "There is nothing to show $when.";
    }

    /** "Which departments were absent more than 5 days?" (3.31.211): how many, and which. @param array<string,mixed> $r @param array<string,mixed> $f @return list<string> */
    private static function matchingGroups(array $r, array $f, string $lang): array
    {
        $ar = $lang === 'ar';
        $m = (string) $r['metric'];
        $rows = (array) ($r['rows'] ?? []);
        $n = (int) ($r['rows_total'] ?? count($rows));
        $when = self::when($r, $lang);
        $w = self::GROUPS[(string) ($r['group_by'] ?? '')] ?? self::GROUPS['department'];
        $cmp = $ar ? ['gt' => 'أكتر من ', 'gte' => 'على الأقل ', 'lt' => 'أقل من ', 'lte' => 'بالكتير ', 'eq' => ''] : ['gt' => 'more than ', 'gte' => 'at least ', 'lt' => 'less than ', 'lte' => 'at most ', 'eq' => 'exactly '];
        $q = ($cmp[(string) $f['op']] ?? '') . self::value($m, (int) $f['value'], $lang, true);
        $name = self::name($m, $lang, true);
        if (!$n) return [$ar ? "مفيش $w[5] $name فيه $q $when." : "No $w[0] had " . self::name($m, $lang) . " of $q $when."];
        $list = self::join(array_map(function ($x) use ($m, $lang, $ar) {
            $k = (string) $x['name'];
            return (isset(self::KINDS[$k]) ? self::KINDS[$k][$ar ? 1 : 0] : $k) . ' (' . self::value($m, $x[$m] ?? 0, $lang, true) . ')';
        }, array_slice($rows, 0, 3)), $lang);
        $more = $n > 3 ? ($ar ? ' وغيرهم' : ' and others') : '';
        return [$ar ? self::n($n, $w, $lang) . " $name " . ($n === 1 ? 'فيه' : 'فيهم') . " $q $when: $list$more." : self::n($n, $w, $lang) . ' had ' . self::name($m, $lang) . " of $q $when: $list$more."];
    }

    /** Day by day: the measure asked about first (its peak day), then the lowest and highest rate and the weekday that repeats. @param array<string,mixed> $r @return list<string> */
    private static function trend(array $r, string $lang): array
    {
        $ar = $lang === 'ar';
        $rows = array_values(array_filter((array) ($r['rows'] ?? []), function ($x) { return ($x['rate'] ?? null) !== null; }));
        $when = self::when($r, $lang);
        if (!$rows) return [$ar ? "مفيش أيام فيها حضور متسجل $when." : "No attendance is recorded $when."];
        $day = function (array $x) use ($lang) { return Wording::day((string) $x['date'], $lang); };
        $peak = function (string $k) use ($rows, $day, $ar, $lang, $when): string {
            $max = max(array_map(function ($x) use ($k) { return (int) $x[$k]; }, $rows));
            if ($max === 0) return $ar ? 'مفيش ' . self::name($k, $lang) . " $when." : 'No ' . self::name($k, $lang) . " $when.";
            $t = array_values(array_filter($rows, function ($x) use ($k, $max) { return (int) $x[$k] === $max; }));
            $rest = count($t) - 1;
            return ($ar ? 'أكتر يوم فيه ' . self::name($k, $lang) . ': ' . $day($t[0]) : 'Most ' . self::name($k, $lang) . ': ' . $day($t[0]))
                . ($rest ? ($ar ? ' و' . self::n($rest, self::DAYS, $lang) . ' غيره' : ' and ' . self::n($rest, self::DAYS, $lang) . ' more') : '') . " ($max)" . '.';
        };
        $m = (string) $r['metric'];
        $out = in_array($m, ['late', 'absent', 'present'], true) ? [$peak($m)] : [];
        $v = array_map(function ($x) { return (int) $x['rate']; }, $rows);
        if (count($rows) === 1 || min($v) === max($v)) { $out[] = $ar ? "نسبة الحضور $when: $v[0]%" . (count($rows) > 1 ? ' كل يوم' : '') . '.' : "Attendance rate $when: $v[0]%" . (count($rows) > 1 ? ' every day' : '') . '.'; return $out; }
        $out[] = $ar ? "نسبة الحضور $when كانت بين " . min($v) . '% و' . max($v) . '%.' : "The attendance rate $when was between " . min($v) . '% and ' . max($v) . '%.';
        $edge = function (int $x) use ($rows, $v, $day, $ar, $lang): string {
            $k = array_keys($v, $x, true);
            $rest = count($k) - 1;
            if ($rest > 1) return self::n(count($k), self::DAYS, $lang) . ($ar ? " بنسبة $x%" : " at $x%");
            return $day($rows[$k[0]]) . ($rest ? ($ar ? ' و' . self::n($rest, self::DAYS, $lang) . ' غيره' : ' and ' . self::n($rest, self::DAYS, $lang) . ' more') : '') . " ($x%)";
        };
        $out[] = $ar ? 'أقل يوم: ' . $edge(min($v)) . '، وأعلى يوم: ' . $edge(max($v)) . '.' : 'Lowest: ' . $edge(min($v)) . '; highest: ' . $edge(max($v)) . '.';
        // A weekday that keeps coming lowest: at least three of it, alone, and clearly under the others.
        $w = [];
        foreach ($rows as $x) $w[(int) gmdate('w', (int) strtotime($x['date'] . ' 12:00:00 UTC'))][] = $x;
        $rate = [];
        foreach ($w as $k => $xs) {
            if (count($xs) < 3) continue;
            $came = 0; $all = 0;
            foreach ($xs as $x) { $came += $x['present'] + $x['late']; $all += $x['present'] + $x['late'] + $x['absent']; }
            if ($all > 0) $rate[$k] = (int) round($came * 100 / $all);
        }
        if (count($rate) >= 2) {
            asort($rate);
            $k = array_keys($rate);
            if ($rate[$k[1]] - $rate[$k[0]] >= self::RATE_STEP) {
                $d = explode(' ', $day($w[$k[0]][0]))[0];
                $out[] = $ar ? "يوم $d هو الأقل في المجمل: {$rate[$k[0]]}%." : "{$d}s are the lowest overall: {$rate[$k[0]]}%.";
            }
        }
        if ($m !== 'late' && max(array_map(function ($x) { return (int) $x['late']; }, $rows)) > 0) $out[] = $peak('late');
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
        // Who appears most, only when the name is in the rows sent (no name leaves that was not already sent).
        $most = function (string $k) use ($rows, $all, $ar): ?array {
            if (!$all) return null;
            $key = function ($x) use ($k, $ar) { return $k === 'approver' && !empty($x['administrators']) ? ($ar ? 'المسؤولين' : 'the administrators') : (string) ($x[$k] ?? ''); };
            $top = self::largest($rows, $key);
            return $top && $top[1] < count($rows) && in_array($top[0], array_map($key, array_slice($rows, 0, ReportQueries::MAX_ROWS)), true) ? $top : null;
        };
        if (isset($t['overdue'], $t['waiting_without_deadline'])) {
            $m = $r['metric'] === 'waiting' ? 'waiting' : 'overdue';
            if (!$n) return [$ar ? ($m === 'overdue' ? 'مفيش طلبات متأخرة عن ميعاد الموافقة دلوقتي.' : 'مفيش طلبات مستنية دلوقتي.') : ($m === 'overdue' ? 'No requests are overdue now.' : 'No requests are waiting now.')];
            $out = [$ar ? self::value($m, $n, $lang) . ' دلوقتي' . ($m === 'overdue' && $t['waiting'] > $n ? " من {$t['waiting']} مستنيين" : '') . '.' : self::value($m, $n, $lang) . ' now' . ($m === 'overdue' && $t['waiting'] > $n ? " of {$t['waiting']} waiting" : '') . '.'];
            $x = (array) $rows[0];
            $with = !empty($x['administrators']) ? ($ar ? 'المسؤولين' : 'the administrators') : (string) $x['approver'];
            $kind = self::KINDS[(string) $x['kind']][$ar ? 1 : 0] ?? (string) $x['kind'];
            if ($x['since'] !== '' && $with !== '') $out[] = $ar ? "الأقدم: طلب $kind لـ{$x['name']}، عند $with من " . Wording::day((string) $x['since'], $lang) . ' (' . Wording::workingHours((int) $x['hours'], $lang) . ').'
                : "Longest waiting: {$x['name']}'s $kind request, with $with since " . Wording::day((string) $x['since'], $lang) . ' (' . Wording::workingHours((int) $x['hours'], $lang) . ').';
            $top = $most('approver');
            if ($top) $out[] = $ar ? "أكبر عدد منهم عند $top[0] ($top[1] من $n)." : "The largest number wait with $top[0] ($top[1] of $n).";
            return $out;
        }
        if (isset($t['changes'])) {
            if (!$n) return [$ar ? "مفيش تغييرات بعد قفل الأسبوع $when." : "No changes were made after the week became final $when."];
            $out = [$ar ? self::value('changes', $n, $lang) . " بعد قفل الأسبوع {$when}، على " . self::n((int) $t['people'], self::PEOPLE, $lang) . '.' : self::value('changes', $n, $lang) . " after the week became final $when, for " . self::n((int) $t['people'], self::PEOPLE, $lang) . '.'];
            if ($t['by_requests'] > 0 && $t['by_edits'] > 0) $out[] = $ar ? "{$t['by_requests']} عن طريق طلبات و{$t['by_edits']} تعديل مباشر." : "{$t['by_requests']} by requests and {$t['by_edits']} by direct edits.";
            elseif ($n > 1) $out[] = $t['by_edits'] > 0 ? ($ar ? 'كلها تعديل مباشر.' : 'All by direct edits.') : ($ar ? 'كلها عن طريق طلبات.' : 'All by requests.');
            $top = $most('name');
            if ($top) $out[] = $ar ? "أكتر حد جدوله اتغير: $top[0] ($top[1])." : "Most changed: $top[0] ($top[1]).";
            return $out;
        }
        if (isset($r['category'])) {
            $k = (string) $r['category'];
            $c = self::name($k, $lang);
            $one = $ar ? (['home' => 'شغال من البيت'][$k] ?? $c) : $c;
            if (!$n) return [$ar ? "مفيش حد $one $when." : "Nobody is $c $when."];
            $of = (int) ($t['people'] ?? 0);
            $out = [$ar ? self::n($n, self::PEOPLE, $lang) . ($of > $n ? " من $of" : '') . ' ' . ($n === 1 ? $one : $c) . " $when." : ($of > $n ? "$n of $of employees" : self::n($n, self::PEOPLE, $lang)) . ($n === 1 ? ' is' : ' are') . " $c $when."];
            $top = $most('department');
            if ($top) $out[] = $ar ? "أكبر عدد منهم من $top[0] ($top[1] من $n)." : "The largest number are from $top[0] ($top[1] of $n).";
            return $out;
        }
        // The plan against attendance: the metric asked about, then who and which day repeat.
        $m = (string) $r['metric'];
        if (!isset($t[$m])) return [];
        $out = [(float) $t[$m] === 0.0 ? ($ar ? 'مفيش ' . self::name($m, $lang) . " $when." : 'No ' . self::name($m, $lang) . " $when.") : self::value($m, $t[$m], $lang) . " $when."];
        $top = $most('name');
        if ($top) $out[] = $ar ? "أكتر حد متكرر: $top[0] ($top[1])." : "Most often: $top[0] ($top[1]).";
        $d = $most('date');
        if ($d) $out[] = $ar ? 'أكتر يوم: ' . Wording::day($d[0], $lang) . " ($d[1])." : 'The day with the largest number: ' . Wording::day($d[0], $lang) . " ($d[1]).";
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

    /** @param bool $definite as the subject or after "highest in": "التأخير", "number in the office" */
    private static function name(string $m, string $lang, bool $definite = false): string
    {
        $n = self::NAMES[$m][$lang === 'ar' ? 1 : 0] ?? $m;
        if (!$definite) return $n;
        $c = ['office' => ['number in the office', 'عدد الموجودين في المكتب'], 'home' => ['number at home', 'عدد الشغالين من البيت'], 'leave' => ['number on leave', 'عدد اللي في إجازة'],
            'business_trip' => ['number on a business trip', 'عدد اللي في مأمورية'], 'off' => ['number off', 'عدد اللي عندهم راحة'], 'not_set' => ['number not planned yet', 'عدد اللي لسه من غير خطة']];
        if (isset($c[$m])) return $c[$m][$lang === 'ar' ? 1 : 0];
        return $lang !== 'ar' ? $n : (['late' => 'التأخير', 'absent' => 'الغياب', 'attended' => 'أيام الحضور', 'present' => 'الحضور في الميعاد', 'missing_sign_out' => 'عدم تسجيل الانصراف', 'leave_days' => 'أيام الإجازات', 'all' => 'الطلبات',
            'approved_requests' => 'طلبات الإجازة المتوافق عليها', 'pending_requests' => 'طلبات الإجازة المستنية', 'waiting' => 'الطلبات المستنية', 'approved' => 'الطلبات المتوافق عليها', 'rejected' => 'الطلبات المرفوضة',
            'withdrawn' => 'الطلبات المسحوبة', 'cancelled' => 'الطلبات الملغية', 'office_days' => 'أيام المكتب', 'home_days' => 'أيام الشغل من البيت', 'off_days' => 'أيام الراحة', 'not_set_days' => 'الأيام اللي من غير خطة'][$m] ?? $n);
    }

    /** "had more than 3 late arrivals" / "عندهم أكتر من 3 مرات تأخير". @return array{one:string,many:string,none:string} */
    private static function condition(string $m, string $op, int $v, string $lang): array
    {
        $rate = in_array($m, self::RATES, true);
        $none = ($op === 'eq' && $v === 0) || ($op === 'lt' && $v === 1) || ($op === 'lte' && $v === 0);
        $any = ($op === 'gt' && $v === 0) || ($op === 'gte' && $v === 1);
        $vb = self::VERBS[in_array($m, self::MINUTES, true) && ($any || $none) ? $m . '_any' : $m] ?? null;
        if (in_array($m, self::MINUTES, true) && !$vb) {
            // A threshold on time: the sum over the period, with its noun.
            $d = Wording::duration($v, $lang, false);
            $late = $m === 'late_minutes';
            if ($lang === 'ar') {
                $q = (['gt' => 'أكتر من ', 'gte' => 'على الأقل ', 'lt' => 'أقل من ', 'lte' => 'بالكتير ', 'eq' => ''][$op] ?? '') . $d;
                if ($m === 'worked_minutes') return ['one' => "مجموع شغله $q", 'many' => "مجموع شغل كل واحد فيهم $q", 'none' => "محدش مجموع شغله $q"];
                return ['one' => ($late ? 'مجموع تأخيره ' : 'مجموع انصرافه البدري ') . $q, 'many' => ($late ? 'مجموع تأخير كل واحد فيهم ' : 'مجموع الانصراف البدري لكل واحد فيهم ') . $q, 'none' => ($late ? 'محدش مجموع تأخيره ' : 'محدش مجموع انصرافه البدري ') . $q];
            }
            if ($m === 'worked_minutes') { $x = 'worked ' . (['gt' => 'more than ', 'gte' => 'at least ', 'lt' => 'less than ', 'lte' => 'at most ', 'eq' => 'exactly '][$op] ?? '') . $d . ' in all'; return ['one' => $x, 'many' => $x, 'none' => $x]; }
            $q = ($late ? 'late by ' : 'leaving early by ') . (['gt' => 'more than ', 'gte' => 'at least ', 'lt' => 'less than ', 'lte' => 'at most ', 'eq' => 'exactly '][$op] ?? '') . $d . ' in all';
            return ['one' => "was $q", 'many' => "were $q", 'none' => "was $q"];
        }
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
        if (in_array($m, ['punctuality_rate', 'commitment_rate'], true)) $x = str_replace('had an ', 'had a ', $x);
        return ['one' => $x, 'many' => $x, 'none' => $x];
    }

    /** "Attendance rate went down from 94% to 91% (from 1–10 November 2026)." @param int|float $from @param int|float $to */
    private static function moved(string $m, $from, $to, string $was, string $lang): string
    {
        $f = self::value($m, $from, $lang); $t = self::value($m, $to, $lang);
        $n = self::name($m, $lang, true);
        if ($lang === 'ar') {
            $w = $was !== '' ? " مقارنة بـ$was" : '';
            $he = in_array($m, ['late', 'absent', 'present', 'late_minutes', 'early_minutes', 'worked_minutes', 'missing_sign_out'], true);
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
