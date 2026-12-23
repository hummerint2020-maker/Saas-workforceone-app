<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * AI on reports (3.31.211, docs/tasks/ai-understanding.md §4 A, C): small slips in what the model picked are put right before
 * ReportQueries::validate(), which stays the strict check. A slip used to refuse a question that was understood, or, worse, to be
 * dropped so that another question was answered: a missing measure became the attendance rate.
 *
 * Only fixed rules, and each one that changes the answer leaves a note the page shows. A place is matched only among the departments
 * and teams this person was sent. What cannot be put right is named in "problem", for one second try.
 *
 * Pure: no WordPress calls.
 */
final class PickRepair
{
    /** Notes shown to the person. */
    public const NOTES = ['until_today', 'own_department'];
    private const KNOWN = ['query', 'period', 'start', 'end', 'compare', 'department', 'team', 'employee_name', 'metric', 'op', 'value', 'group_by', 'sort', 'limit', 'reason',
        'language', 'clarify', 'suggestion', 'kind', 'status', 'category', 'date', 'weekday', 'place'];

    /** Words for the same department, each group normalised by ReportQueries::normaliseName(). */
    private const SAME = [
        ['hr', 'human resources', 'الموارد البشريه', 'موارد بشريه', 'شئون العاملين', 'شؤون العاملين', 'شئون الموظفين'],
        ['it', 'information technology', 'تكنولوجيا المعلومات', 'تقنيه المعلومات', 'نظم المعلومات', 'الاي تي'],
        ['finance', 'accounting', 'accounts', 'الحسابات', 'الماليه', 'المحاسبه', 'الاداره الماليه'],
        ['sales', 'المبيعات', 'مبيعات', 'mabe3at', 'el mabe3at'],
        ['marketing', 'التسويق', 'تسويق'],
        ['operations', 'العمليات', 'التشغيل', 'عمليات'],
        ['customer service', 'customer support', 'خدمه العملاء'],
        ['purchasing', 'procurement', 'المشتريات'],
        ['warehouse', 'warehouses', 'المخازن', 'المخزن'],
        ['production', 'الانتاج'],
        ['quality', 'الجوده'],
        ['legal', 'الشئون القانونيه', 'القانونيه'],
        ['security', 'الامن'],
        ['engineering', 'الهندسه', 'الهندسيه'],
        ['management', 'الاداره', 'الاداره العليا'],
        ['design', 'التصميم'],
        ['maintenance', 'الصيانه'],
        ['logistics', 'اللوجستيات', 'النقل'],
    ];

    /** The measure a question names when the pick has none, the first that matches. */
    private const WORDS = [
        'late_minutes' => '(?:دقايق|دقائق|ساعات|مده)\s+(?:ال)?تاخير|late\s+minutes|minutes\s+late|minutes\s+of\s+lateness',
        'missing_sign_out' => 'انصراف|sign.?out|enseraf|ensraf',
        'early_minutes' => 'مشي?وا?\s+بدري|انصراف\s+مبكر|left\s+early|early\s+leave|badri',
        'punctuality_rate' => 'التزام|انضباط|punctual',
        'pending_requests' => '(?:اجاز\p{L}*).*(?:متوافق|معلق|مستني|منتظر)|pending\s+leave|leave.*pending|agaz\w*.*(?:mat|lessa)',
        'leave_days' => 'اجاز\p{L}*|\bleave\b|agaz\w*',
        'absent' => 'غايب|غاب\p{L}*|غياب|absen\w*|\bghab\w*|ghi?yab|ghiab',
        'late' => 'تاخر|تاخير|متاخر|\blate\w*|et2a|takh|t2a',
        'attendance_rate' => 'نسبه\s+(?:ال)?حضور|attendance\s+rate|nesbet',
        'present' => 'حضر|حضور|حاضر|present|7ad|7od',
    ];

    private const PERIOD_WORDS = [
        'today' => 'النهارده|انهارده|today|e?nn?aharda',
        'yesterday' => 'امبارح|امس|yesterday|embare7|emb?are7',
        'this_week' => '(?:هذا\s+)?الاسبوع\s+(?:ده|الحالي|دا)|هذا\s+الاسبوع|this\s+week|el\s?[eo]sbo[o3]3?\s+da',
        'last_week' => 'الاسبوع\s+(?:اللي\s+فات|الماضي|السابق)|last\s+week|el\s?[eo]sbo[o3]3?\s+(?:elly|elli|ely)\s+fat',
        'this_month' => 'الشهر\s+(?:ده|الحالي|دا)|هذا\s+الشهر|this\s+month|el\s?shahr\s+da',
        'last_month' => 'الشهر\s+(?:اللي\s+فات|الماضي|السابق)|last\s+month|el\s?shahr\s+(?:elly|elli|ely)\s+fat',
    ];
    private const DAYS_AR = ['الأحد', 'الاتنين', 'التلات', 'الأربع', 'الخميس', 'الجمعة', 'السبت'];
    /** The weekdays as they are written, normalised, Sunday first. */
    private const DAY_WORDS = ['الاحد|احد|sunday|el\s?7ad', 'الاتنين|الاثنين|اتنين|monday|el\s?[ei]?tnein', 'التلات|الثلاثاء|التلاتاء|تلات|tuesday|el\s?talat', 'الاربع|الاربعاء|اربع|wednesday|el\s?2?arba3',
        'الخميس|خميس|thursday|el\s?5[ae]m[ei]s|el\s?kham[ei]s', 'الجمعه|جمعه|friday|el\s?gom3a', 'السبت|سبت|saturday|el\s?sabt'];
    private const PASSED = '/اللي\s+فات|الماضي|السابق|\blast\b|\bpast\b|\bprevious\b|\b(?:elly|elli|ely)\s+fat\b/u';
    private const WEEK = '/اسبوع|\bweek\b|\b(?:el)?\s?[eo]?sbo[o3]/u';
    /** Not the name of a place. */
    private const NO_PLACE = ['الاقسام', 'اقسام', 'كل الاقسام', 'قسم', 'القسم', 'الفرق', 'الفريق', 'departments', 'department', 'all departments', 'teams', 'team', 'الشركه', 'الشركه كلها', 'company', 'the company', 'everyone', 'الكل', 'كل الموظفين', 'الموظفين'];

    /**
     * @param array<string,mixed> $pick the model's, untrusted @param array<string,mixed> $ctx ReportQueries::validate()'s
     * @param array<string,string> $departments ref => name @param array<string,string> $teams ref => name
     * @return array{pick:array<string,mixed>,notes:list<string>,problem:string} problem: '' | metric | day
     */
    public static function fix(array $pick, array $ctx, string $question, array $departments = [], array $teams = []): array
    {
        $notes = [];
        $pick = array_intersect_key($pick, array_flip(self::KNOWN));
        foreach (['op', 'place', 'employee_name', 'start', 'end', 'date', 'weekday', 'kind', 'status', 'category', 'department', 'team', 'reason', 'metric', 'period', 'clarify', 'suggestion'] as $k) {
            if (!array_key_exists($k, $pick)) continue;
            $v = is_string($pick[$k]) ? trim($pick[$k]) : '';
            if (in_array(strtolower($v), ['', 'none', 'null', 'any', 'n/a'], true) || (strtolower($v) === 'all' && $k !== 'metric')) unset($pick[$k]);
            else $pick[$k] = $v;
        }
        foreach (['value', 'limit'] as $k) if (array_key_exists($k, $pick)) {
            $n = self::whole($pick[$k]);
            if ($n === null || ($k === 'limit' && $n < 1)) unset($pick[$k]); else $pick[$k] = $n;
        }
        $q = is_string($pick['query'] ?? null) ? trim($pick['query']) : '';
        $r = !empty($ctx['requests']);
        $sc = !empty($ctx['schedule']);
        if ($q === '' || $q === 'none') {
            unset($pick['place'], $pick['date'], $pick['weekday'], $pick['kind'], $pick['status'], $pick['category']);
            return ['pick' => $pick, 'notes' => [], 'problem' => ''];
        }
        $text = ReportQueries::normaliseName(ReportAnswer::digits($question));
        $who = (bool) preg_match('/\b(?:مين|من\s+(?:هم|هو|الذي|الذين|اللي|غاب|تاخر|لديه|حضر|سجل)|who|whose|which\s+employees?|meen|min)\b/u', $text);

        // Leave next week is in the schedule, not in the leave report.
        if ($sc && in_array($q, ['leave_people', 'leave_totals'], true) && ($pick['period'] ?? '') === 'next_week') {
            $q = 'schedule_people';
            $pick['metric'] = 'leave_days';
            if (!isset($pick['op'])) { $pick['op'] = 'gt'; $pick['value'] = 0; }
        }
        [$q, $pick] = self::schedule($q, $pick, $ctx, $text, $who);
        // The status of a request is its measure.
        if (in_array($q, ['requests_people', 'requests_totals'], true) && isset($pick['status']) && in_array($pick['metric'] ?? 'all', ['all', $pick['status']], true)) $pick['metric'] = $pick['status'];
        if (strpos($q, 'schedule_day') !== 0) unset($pick['category']);
        unset($pick['status']);
        if (strpos($q, 'requests_') !== 0) unset($pick['kind']);
        // Absence is not leave: a question with a word for absence and none for leave, read as leave days.
        if (in_array($q, ['leave_people', 'leave_totals'], true) && ($pick['metric'] ?? 'leave_days') === 'leave_days'
            && preg_match('/' . self::WORDS['absent'] . '/u', $text) && !preg_match('/' . self::WORDS['leave_days'] . '/u', $text)) $pick['metric'] = 'absent';
        [$q, $metric] = self::metric($q, (string) ($pick['metric'] ?? ''), $text, $r, $sc);
        $pick['query'] = $q;
        if ($metric === null) return ['pick' => $pick, 'notes' => [], 'problem' => 'metric'];
        $pick['metric'] = $metric;

        // A condition is both halves; the missing half is taken from the question, never made up.
        $pick = self::condition($pick, $q, $text, $who);

        // One day, for every report.
        if ($q !== 'schedule_day') {
            // The weekday that is also today, in a question about the past: last week's or today? Asked once, in the plugin's own words.
            if (empty($ctx['asked']) && self::whichDay($pick, $ctx, $text)) {
                $ar = ReportQueries::answerLanguage($pick, $question) === 'ar';
                $n = (int) gmdate('w', strtotime($ctx['today'] . ' 12:00'));
                return ['pick' => ['query' => 'none', 'reason' => 'unclear', 'language' => $ar ? 'ar' : 'en',
                    'clarify' => $ar ? 'تقصد النهارده ولا ' . self::DAYS_AR[$n] . ' اللي فات؟' : 'Do you mean today or last ' . ucfirst(ReportQueries::WEEKDAYS[$n]) . '?'], 'notes' => [], 'problem' => ''];
            }
            // "Last Wednesday" is the latest one before today, unless a week is named.
            if (isset($pick['weekday']) && preg_match(self::PASSED, $text) && !preg_match(self::WEEK, $text)) {
                $yesterday = gmdate('Y-m-d', strtotime($ctx['today'] . ' 12:00') - 86400);
                [$day] = self::day(['weekday' => $pick['weekday']], ['today' => $yesterday] + $ctx);
                if ($day !== '') $pick['date'] = $day;
            }
            [$day, $bad] = self::day($pick, $ctx);
            if ($bad) return ['pick' => $pick, 'notes' => [], 'problem' => 'day'];
            if ($day !== '') { $pick['period'] = 'custom'; $pick['start'] = $day; $pick['end'] = $day; }
            unset($pick['date'], $pick['weekday']);
        }
        // The period in the question's own words, when it names one and only one ("this week" picked as last week).
        if (in_array($pick['period'] ?? '', ReportQueries::PERIODS, true) && $pick['period'] !== 'custom' && ($pick['compare'] ?? 'none') === 'none' && !isset($pick['date']) && !isset($pick['weekday'])) {
            $named = array_keys(array_filter(self::PERIOD_WORDS, static function (string $re) use ($text): bool { return (bool) preg_match('/(?:^|\s)(?:' . $re . ')(?=$|[\s؟?.,،!])/u', $text); }));
            if (count($named) === 1) $pick['period'] = $named[0];
        }
        // Up to today for what already happened.
        $today = (string) $ctx['today'];
        if (($pick['period'] ?? '') === 'custom' && !in_array($q, ['schedule_people', 'schedule_changes', 'schedule_day'], true)
            && ($pick['start'] ?? '9') <= $today && ($pick['end'] ?? '') > $today) { $pick['end'] = $today; $notes[] = 'until_today'; }

        // A place by its reference, else by its name or a word for it, among those this person was sent.
        foreach ([['department', $departments], ['team', $teams]] as [$k, $list]) {
            if (isset($pick[$k]) && !isset($list[$pick[$k]])) {
                $ref = self::place($pick[$k], $list);
                if ($ref !== '') $pick[$k] = $ref;
            }
        }
        if (isset($pick['place']) && in_array(ReportQueries::normaliseName($pick['place']), self::NO_PLACE, true)) unset($pick['place']);
        if (isset($pick['place']) && !isset($pick['department']) && !isset($pick['team'])) {
            $ref = self::place($pick['place'], $departments);
            if ($ref !== '') $pick['department'] = $ref;
            elseif (($ref = self::place($pick['place'], $teams)) !== '') $pick['team'] = $ref;
            else $pick['department'] = $pick['place'];   // refused by validate() as outside what they see, never answered for everyone
        }
        unset($pick['place']);
        // A manager's reports are one department: "which department" is answered for it.
        if (($pick['group_by'] ?? '') === 'department' && empty($ctx['admin'])) { $pick['group_by'] = 'none'; $notes[] = 'own_department'; }
        return ['pick' => $pick, 'notes' => $notes, 'problem' => ''];
    }

    /** The reference of a department or team written as a name; '' when none or several. @param array<string,string> $list ref => name */
    public static function place(string $written, array $list): string
    {
        $bare = static function (string $s): string { return trim((string) preg_replace('/^(?:قسم|اداره|فريق|department|team|the)\s+|\s+(?:department|team|dept)$/u', '', ReportQueries::normaliseName($s))); };
        $w = $bare($written);
        if ($w === '') return '';
        $hits = [];
        foreach ($list as $ref => $name) if ($bare($name) === $w) $hits[] = (string) $ref;
        if (count($hits) === 1) return $hits[0];
        foreach (self::SAME as $words) {
            if (!in_array($w, $words, true)) continue;
            $hits = [];
            foreach ($list as $ref => $name) if (in_array($bare($name), $words, true)) $hits[] = (string) $ref;
            if (count($hits) === 1) return $hits[0];
        }
        // A part of one name only ("Analysis" for "IT Business Analysis"), of three letters or more.
        if (mb_strlen($w) < 3) return '';
        $hits = [];
        foreach ($list as $ref => $name) if (mb_strpos(' ' . $bare($name) . ' ', ' ' . $w . ' ') !== false) $hits[] = (string) $ref;
        return count($hits) === 1 ? $hits[0] : '';
    }

    /** @param mixed $v */
    private static function whole($v): ?int
    {
        if (is_int($v)) return $v;
        if (is_float($v) && floor($v) === $v && abs($v) < 1e6) return (int) $v;
        if (is_string($v) && preg_match('/^\s*\d{1,5}(?:\.0+)?\s*$/', ReportAnswer::digits($v))) return (int) trim(ReportAnswer::digits($v));
        return null;
    }

    /**
     * The measure, one the query has: another name for it, or the query that has it. null: none was picked and the question names none.
     * @return array{0:string,1:string|null}
     */
    private static function metric(string $q, string $m, string $text, bool $r, bool $sc): array
    {
        $of = static function (string $q): array {
            $k = ['attendance_people' => ReportQueries::ATTENDANCE, 'attendance_totals' => ReportQueries::ATTENDANCE, 'attendance_trend' => ReportQueries::TREND,
                'leave_people' => ReportQueries::LEAVE, 'leave_totals' => ReportQueries::LEAVE, 'requests_people' => ReportQueries::REQUESTS, 'requests_totals' => ReportQueries::REQUESTS,
                'requests_overdue' => ReportQueries::OVERDUE, 'schedule_day' => ReportQueries::SCHEDULE_DAY, 'schedule_people' => ReportQueries::SCHEDULE_PEOPLE,
                'schedule_vs_attendance' => ReportQueries::VS, 'schedule_changes' => ReportQueries::CHANGES];
            return $k[$q] ?? [];
        };
        $own = $of($q);
        if (!$own) return [$q, $m];   // not a query of ours: validate() refuses it
        if ($m === '') {
            foreach (self::WORDS as $k => $re) if (preg_match('/' . $re . '/u', $text)) { $m = $k; break; }
            if (!in_array($q, ['attendance_people', 'attendance_totals', 'leave_people', 'leave_totals'], true) && !in_array($m, $own, true)) $m = '';   // "overdue requests" is not lateness
            // Lists of requests and the plan have a plain first meaning ("all", "office"); attendance and leave have none.
            if ($m === '' && !in_array($q, ['attendance_people', 'attendance_totals', 'leave_people', 'leave_totals'], true)) return [$q, $own[0]];
            if ($m === '') return [$q, null];
        }
        if (in_array($m, $own, true)) return [$q, $m];
        $same = ['rate' => 'attendance_rate', 'attendance_rate' => 'rate', 'office' => 'office_days', 'home' => 'home_days', 'leave' => 'leave_days', 'off' => 'off_days', 'not_set' => 'not_set_days',
            'office_days' => 'office', 'home_days' => 'home', 'leave_days' => 'leave', 'off_days' => 'off', 'not_set_days' => 'not_set'];
        if (isset($same[$m]) && in_array($same[$m], $own, true)) return [$q, $same[$m]];
        $tail = substr($q, -7) === '_people' ? '_people' : '_totals';
        foreach (['attendance' => true, 'leave' => true, 'requests' => $r] as $family => $on) if ($on && in_array($m, $of($family . $tail), true)) return [$family . $tail, $m];
        if ($sc && in_array($m, ReportQueries::SCHEDULE_PEOPLE, true)) return ['schedule_people', $m];
        return [$q, in_array($q, ['attendance_people', 'attendance_totals', 'leave_people', 'leave_totals'], true) ? null : $own[0]];
    }

    /** "Who" is a list of names; a week is not one day. @param array<string,mixed> $pick @param array<string,mixed> $ctx @return array{0:string,1:array<string,mixed>} */
    private static function schedule(string $q, array $pick, array $ctx, string $text, bool $who): array
    {
        $days = ['office' => 'office_days', 'home' => 'home_days', 'leave' => 'leave_days', 'off' => 'off_days', 'not_set' => 'not_set_days'];
        $cat = (string) ($pick['category'] ?? '');
        if ($q === 'schedule_people' && isset($days[$cat])) {
            $pick['metric'] = $days[$cat];
            if (!isset($pick['op'])) { $pick['op'] = 'gt'; $pick['value'] = 0; }
        }
        if ($q !== 'schedule_day') return [$q, $pick];
        $m = (string) ($pick['metric'] ?? '');
        $one = isset($pick['date']) || isset($pick['weekday']) || in_array($pick['period'] ?? '', ['', 'today', 'yesterday'], true);
        if (!$one && in_array($pick['period'], ['this_week', 'last_week', 'next_week'], true)) {
            $c = isset($days[$cat]) ? $cat : (isset($days[$m]) ? $m : 'office');
            $pick['metric'] = $days[$c];
            if (!isset($pick['op'])) { $pick['op'] = 'gt'; $pick['value'] = 0; }
            return ['schedule_people', $pick];
        }
        // "How many" is the count, not the names.
        if (!$who && $cat !== '' && preg_match('/(?:^|\s)كام\s|\bhow many\b|\bkam\b/u', $text)) { $pick['metric'] = $cat; unset($pick['category']); $cat = ''; }
        if ($who && $cat === '' && in_array($m, ReportQueries::CATEGORIES, true) && ($pick['group_by'] ?? 'none') === 'none') $pick['category'] = $m;
        // "Who was in the office on Sunday" is the Sunday that passed.
        if (isset($pick['weekday']) && !isset($pick['date']) && !isset($pick['period']) && preg_match('/\b(?:كان|كانوا|was|were|kan|kano)\b/u', $text)) {
            [$day] = self::day($pick, $ctx);
            if ($day !== '') { $pick['date'] = $day; unset($pick['weekday']); }
        }
        return [$q, $pick];
    }

    /** @param array<string,mixed> $pick @return array<string,mixed> */
    private static function condition(array $pick, string $q, string $text, bool $who): array
    {
        $op = (string) ($pick['op'] ?? '');
        $v = $pick['value'] ?? null;
        if (substr($q, -7) !== '_people' && $q !== 'schedule_vs_attendance' && $q !== 'requests_overdue') { unset($pick['op'], $pick['value']); return $pick; }
        if ($op !== '' && $v === null) {
            if ($who && $op === 'gt') $pick['value'] = 0; else unset($pick['op']);
        } elseif ($op === '' && $v !== null) {
            unset($pick['value']);
            if ($v > 0 && preg_match('/(?<!\d)' . $v . '(?!\d)/', $text) && ($pick['limit'] ?? null) !== $v) {
                $pick['value'] = $v;
                $pick['op'] = 'eq';
                foreach (['gte' => 'علي الاقل|at least|or more|فاكثر|فاكتر', 'lte' => 'علي الاكثر|بحد اقصي|at most', 'gt' => 'اك[تث]ر من|more than|over|aktar', 'lt' => 'اقل من|fewer than|less than|under|a2al'] as $k => $re)
                    if (preg_match('/(?:' . $re . ')/u', $text)) { $pick['op'] = $k; break; }
            }
        }
        return $pick;
    }

    /** @param array<string,mixed> $pick @param array<string,mixed> $ctx */
    private static function whichDay(array $pick, array $ctx, string $text): bool
    {
        $n = (int) gmdate('w', strtotime($ctx['today'] . ' 12:00'));
        if (strtolower((string) ($pick['weekday'] ?? '')) !== ReportQueries::WEEKDAYS[$n] && ($pick['date'] ?? $pick['start'] ?? '') !== $ctx['today']) return false;
        return preg_match('/(?:^|\s)(?:' . self::DAY_WORDS[$n] . ')(?=$|[\s؟?.,،!])/u', $text)
            && !preg_match(self::PASSED, $text) && !preg_match(self::WEEK, $text)
            && !preg_match('/النهارده|انهارده|اليوم|today|e?n?naha?r?da|\d|\b(?:this|ده|كل|every|kol)\b/u', (string) preg_replace('/\b(?:5amis|5ames|el5ames|2etnein|2arba3|gom3a|et2\S*|[a-z]*\d[a-z]+)\b/u', '', $text));
    }

    /**
     * A date or a weekday as one day that has come: the weekday in the week named, else the latest one up to today.
     * @param array<string,mixed> $pick @param array<string,mixed> $ctx @return array{0:string,1:bool} the day ('' = none asked), and whether it could not be read
     */
    private static function day(array $pick, array $ctx): array
    {
        if (isset($pick['date'])) return preg_match('/^\d{4}-\d{2}-\d{2}$/', $pick['date']) ? [$pick['date'], false] : ['', true];
        if (!isset($pick['weekday'])) return ['', false];
        $n = array_search(strtolower($pick['weekday']), ReportQueries::WEEKDAYS, true);
        if ($n === false) return ['', true];
        $today = strtotime($ctx['today'] . ' 12:00');
        $back = ((int) gmdate('w', $today) - (int) $n + 7) % 7;
        $t = $today - $back * 86400;
        $p = (string) ($pick['period'] ?? '');
        if (in_array($p, ['last_week', 'this_week'], true) && isset($ctx['ranges'][$p])) {
            $s = strtotime($ctx['ranges'][$p][0] . ' 12:00');
            $t = $s + (((int) $n - (int) gmdate('w', $s) + 7) % 7) * 86400;
        }
        return [gmdate('Y-m-d', $t), false];
    }
}
