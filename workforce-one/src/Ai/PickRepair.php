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
    public const NOTES = ['until_today', 'own_department', 'near_place', 'no_condition'];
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

    private const ON_TIME = 'م(?:ي)?عاد|موعد|مواعيد|في\s+الوقت|بدري|\bon\s?time\b|\bpunctual|\bearly\b|m[ai]?3ad|mawa3';
    private const COMMITTED = 'ملتزم\p{L}*|(?:ال)?التزام\p{L}*|منضبط\p{L}*|انضباط\p{L}*|\bcommit(?:ted|ment)\b|\bm[ou]lta[zs][ei]m\w*';
    /** The measure a question names when the pick has none, the first that matches. */
    private const WORDS = [
        'late_minutes' => '(?:دقايق|دقائق|ساعات|مده)\s+(?:ال)?تاخير|late\s+minutes|minutes\s+late|minutes\s+of\s+lateness',
        'early_minutes' => 'مشي?وا?\s+بدري|انصراف\s+مبكر|left\s+early|early\s+leave|badri',
        'missing_sign_out' => 'انصراف|sign.?out|enseraf|ensraf',
        'punctuality_rate' => 'التزام\p{L}*\s+بال(?:مواعيد|وقت)|punctual',
        'commitment_rate' => self::COMMITTED,
        'worked_minutes' => 'ساعات\s+(?:ال)?(?:شغل|عمل)|(?:worked|working)\s+hours|hours\s+worked|worked\s+the\s+most|اشتغل\p{L}*\s+(?:اكتر|ساعات)',
        'pending_requests' => '(?:اجاز\p{L}*).*(?:متوافق|معلق|مستني|منتظر)|pending\s+leave|leave.*pending|agaz\w*.*(?:mat|lessa)',
        'leave_days' => 'اجاز\p{L}*|\bleave\b|agaz\w*',
        'absent' => 'غايب|\b[يتب]{1,2}غيب\p{L}*|غاب\p{L}*|غياب|absen\w*|\bghab\w*|ghi?yab|ghiab',
        'late' => 'تاخر|تاخير|متاخر|\blate\w*|et2a|takh|t2a',
        'attendance_rate' => 'نسبه\s+(?:ال)?حضور|attendance\s+rate|nesbet',
        'present' => self::ON_TIME,
        'attended' => 'حضر|حضور|حاضر|present|attend|\bcame\b|7ad|7od',
    ];

    private const PERIOD_WORDS = [
        'today' => 'النهارده|انهارده|today|e?nn?aharda',
        'yesterday' => 'امبارح|امس|yesterday|embare7|emb?are7',
        'this_week' => '(?:هذا\s+)?الاسبوع\s+(?:ده|الحالي|دا)|هذا\s+الاسبوع|this\s+week|el\s?[eo]sbo[o3]3?\s+da',
        'last_week' => 'الاسبوع\s+(?:اللي\s+فات|الماضي|السابق)|last\s+week|el\s?[eo]sbo[o3]3?\s+(?:elly|elli|ely)\s+fat',
        'this_month' => 'الشهر\s+(?:ده|الحالي|دا)|هذا\s+الشهر|this\s+month|el\s?shahr\s+da',
        'last_month' => 'الشهر\s+(?:اللي\s+فات|الماضي|السابق)|last\s+month|el\s?shahr\s+(?:elly|elli|ely)\s+fat',
    ];
    private const WAS = '/\b(?:كان|كانوا|كانت|اشتغل\p{L}*|حضر\p{L}*|راح(?!\s+[يتن])|راحوا|جه|جت|جم|نزل\p{L}*|was|were|worked|came|went|attended|kan|kano|eshtaghal\w*|7adar\w*)\b/u';
    private const DAYS_AR = ['الأحد', 'الاتنين', 'التلات', 'الأربع', 'الخميس', 'الجمعة', 'السبت'];
    /** The weekdays as they are written, normalised, Sunday first. */
    private const DAY_WORDS = ['الاحد|احد|sunday|el\s?7ad', 'الاتنين|الاثنين|اتنين|monday|el\s?[ei]?tnein', 'التلات|الثلاثاء|التلاتاء|تلات|tuesday|el\s?talat', 'الاربع|الاربعاء|اربع|wednesday|el\s?2?arba3',
        'الخميس|خميس|thursday|el\s?5[ae]m[ei]s|el\s?kham[ei]s', 'الجمعه|جمعه|friday|el\s?gom3a', 'السبت|سبت|saturday|el\s?sabt'];
    private const PASSED = '/اللي\s+فات|الماضي|السابق|\blast\b|\bpast\b|\bprevious\b|\b(?:elly|elli|ely)\s+fat\b/u';
    /** "The month that passed" says nothing about which day. */
    private const LAST_LONG = '/(?:الشهر|الاسبوع|السنه|العام|shahr|esbo\S*)\s+(?:اللي\s+فات|الماضي|السابق|(?:elly|elli|ely)\s+fat)|\b(?:last|past|previous)\s+(?:month|week|year)\b/u';
    private const NEXT = '/الجاي|القادم|المقبل|\bnext\b|\bcoming\b|\b(?:el\s?)?gay\b/u';
    /** Several days of one name, or one in a month: not one day. */
    private const MANY_DAYS = '/شهر|\bmonth\b|shahr|ايام\s+ال|(?:^|\s)(?:كل|every|each|kol)\s+(?:يوم\s+|youm\s+)?(?:(?:ال)?(?:احد|ا[تث]نين|تلات|ثلاثاء|اربع|خميس|جمعه|سبت)|(?:sun|mon|tues|wednes|thurs|fri|satur)day|(?:el\s?)?(?:7ad|2?etnein|talat|2?arba3|5amis|5ames|gom3a|sabt))|\b(?:sun|mon|tues|wednes|thurs|fri|satur)days\b|قبل\s+اللي\s+فات|before\s+last/u';
    private const HOW_MANY_PEOPLE = '/(?:^|\s)(?:كام|كم|عدد)\s+(?:ال)?(?:موظف\p{L}*|واحد|شخص|حد|الموظفين)|\bhow\s+many\s+(?:employees|people|staff|persons)\b|\bkam\s+(?:wa7ed|wahed|mowaz\w*|7ad)\b/u';
    /** Before a period these make it a limit or something compared with, not the period asked about. */
    private const NOT_THE_PERIOD = '(?:لحد|لغايه|حتي|الي|من|عن|زي|قبل|بعد|بين|مقارنه|until|till|up\s+to|to|as\s+of|by|since|than|vs|versus|with|before|after|from|and|le7ad|3an|men)';
    private const WEEK = '/اسبوع|\bweek\b|\b(?:el)?\s?[eo]?sbo[o3]/u';
    /** Not the name of a place. */
    private const NO_PLACE = ['الاقسام', 'اقسام', 'كل الاقسام', 'قسم', 'القسم', 'الفرق', 'الفريق', 'departments', 'department', 'all departments', 'teams', 'team', 'كل قسم', 'اي قسم', 'every department', 'each department', 'any department', 'المكتب', 'مكتب', 'office', 'the office', 'البيت', 'بيت', 'من البيت', 'home', 'from home', 'الشغل', 'العمل', 'work', 'الشركه', 'الشركه كلها', 'company', 'the company', 'everyone', 'الكل', 'كل الموظفين', 'الموظفين'];

    /**
     * @param array<string,mixed> $pick the model's, untrusted @param array<string,mixed> $ctx ReportQueries::validate()'s
     * @param array<string,string> $departments ref => name @param array<string,string> $teams ref => name
     * @return array{pick:array<string,mixed>,notes:list<string>,problem:string} problem: '' | metric | condition | day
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
        if ($sc && in_array($q, ['leave_people', 'leave_totals'], true) && (($pick['period'] ?? '') === 'next_week' || (isset($pick['weekday']) && preg_match(self::NEXT, $text)))) {
            $q = 'schedule_people';
            $pick['metric'] = 'leave_days';
            if (!isset($pick['op'])) { $pick['op'] = 'gt'; $pick['value'] = 0; }
        }
        [$q, $pick] = self::schedule($q, $pick, $ctx, $text, $who);
        // The status of a request is its measure, whatever leave's word for it was picked; a question about requests stays one.
        if (in_array($q, ['requests_people', 'requests_totals'], true)) {
            $m = ['pending_requests' => 'waiting', 'approved_requests' => 'approved'][$pick['metric'] ?? ''] ?? ($pick['metric'] ?? '');
            if (isset($pick['status']) && ($m === 'all' || !in_array($m, ReportQueries::REQUESTS, true))) $m = $pick['status'];
            if (isset($pick['kind']) && $pick['kind'] !== 'leave' && !in_array($m, ReportQueries::REQUESTS, true)) $m = 'all';
            if ($m !== '') $pick['metric'] = $m;
        }
        if (strpos($q, 'schedule_day') !== 0) unset($pick['category']);
        unset($pick['status']);
        if (strpos($q, 'requests_') !== 0) unset($pick['kind']);
        if (in_array($q, ['attendance_people', 'attendance_totals'], true)) [$q, $pick] = self::committed($q, $pick, $text, $who, array_merge($departments, $teams));
        // Coming early is not leaving early.
        if (($pick['metric'] ?? '') === 'early_minutes' && preg_match('/(?:^|\s)(?:جه|جت|جم|جاي|بييجي|بيجي|وصل\p{L}*|بيوصل\p{L}*|حضر\p{L}*|بيحضر\p{L}*)\s+بدري|\b(?:came|come|comes|arrived?|arrives)\s+early|\bgeh\s+badri/u', $text)) $pick['metric'] = 'present';
        // Who came is everyone who came, the late ones too; "present" in the reports is on time only.
        if (in_array($q, ['attendance_people', 'attendance_totals'], true) && ($pick['metric'] ?? '') === 'present' && !preg_match('/' . self::ON_TIME . '|' . self::WORDS['late'] . '|م[ظض]بوط/u', $text)) $pick['metric'] = 'attended';
        // Absence is not leave: a question with a word for absence and none for leave, read as leave days.
        if (in_array($q, ['leave_people', 'leave_totals'], true) && ($pick['metric'] ?? 'leave_days') === 'leave_days'
            && preg_match('/' . self::WORDS['absent'] . '/u', $text) && !preg_match('/' . self::WORDS['leave_days'] . '|\bleaves\b|vacation|holiday|days?\s+off|\bsick|annual|مرضي|اعتيادي|عارض|سنوي|ب(?:ال)?اذن|بعذر|\bexcused|authori[sz]ed|permission/u', $text)) $pick['metric'] = 'absent';
        [$q, $metric] = self::metric($q, (string) ($pick['metric'] ?? ''), $text, $r, $sc);
        $pick['query'] = $q;
        if ($metric === null) return ['pick' => $pick, 'notes' => [], 'problem' => 'metric'];
        $pick['metric'] = $metric;

        // A condition is both halves; the missing half is taken from the question, never made up.
        [$pick, $bad] = self::condition($pick, $q, $text, $who);
        if ($bad !== '') return ['pick' => $pick, 'notes' => [], 'problem' => $bad];
        $q = (string) $pick['query'];
        // "Under 80%", "fewer than 3 days": the lowest first (3.31.201 SaaS). The order has to be filled in, so "desc" there says nothing by itself.
        if (in_array($pick['op'] ?? '', ['lt', 'lte'], true) && !preg_match('/تنازلي|(?:من\s+)?(?:ال)?اعلي\s+(?:الاول|للاقل)|\bdescending\b|\bhighest\s+first\b/u', $text)) $pick['sort'] = 'asc';
        // The waiting requests are listed whole: a condition on them is not computed, so it is said and never shown as applied.
        if ($q === 'requests_overdue' && isset($pick['op'])) {
            if (!($pick['op'] === 'gt' && $pick['value'] === 0)) $notes[] = 'no_condition';
            unset($pick['op'], $pick['value']);
        }
        $pick = self::hours($pick, $text);

        // One day, for every report.
        if ($q !== 'schedule_day') {
            // The weekday that is also today, in a question about the past: last week's or today? Asked once, in the plugin's own words.
            if (empty($ctx['asked']) && self::whichDay($pick, $ctx, $text)) {
                $ar = ReportQueries::answerLanguage($pick, $question) === 'ar';
                $n = (int) gmdate('w', strtotime($ctx['today'] . ' 12:00'));
                return ['pick' => ['query' => 'none', 'reason' => 'unclear', 'language' => $ar ? 'ar' : 'en',
                    'clarify' => $ar ? 'تقصد النهارده ولا ' . self::DAYS_AR[$n] . ' اللي فات؟' : 'Do you mean today or last ' . ucfirst(ReportQueries::WEEKDAYS[$n]) . '?'], 'notes' => [], 'problem' => ''];
            }
            // "Last Wednesday" worked out by the AI as a date a week too early: worked out here instead, unless the question writes the date.
            if (isset($pick['date'], $pick['weekday']) && $pick['date'] < $ctx['today'] && self::passed($text) && !preg_match('/\d/', $text) && !preg_match(self::MANY_DAYS, $text) && !preg_match(self::WEEK, $text)
                && preg_match('/^\d{4}-\d{2}-\d{2}$/', $pick['date']) && ReportQueries::WEEKDAYS[(int) gmdate('w', (int) strtotime($pick['date'] . ' 12:00'))] === strtolower($pick['weekday'])) unset($pick['date']);
            if (isset($pick['weekday']) && (!isset($pick['date']) || $pick['date'] === $ctx['today'])) {
                $passed = self::passed($text);
                $n = array_search(strtolower($pick['weekday']), ReportQueries::WEEKDAYS, true);
                if (preg_match(self::MANY_DAYS, $text)) return ['pick' => $pick, 'notes' => [], 'problem' => 'day'];
                if (!$passed && $n !== false && (preg_match(self::NEXT, $text) || ($pick['period'] ?? '') === 'next_week'
                    || ($q === 'schedule_people' && !in_array($pick['period'] ?? '', ['this_week', 'last_week'], true) && !preg_match(self::WAS, $text)))) {
                    // One that is coming: from the schedule; attendance for it is refused as the future.
                    $weeks = (array) ($ctx['weeks'] ?? []);
                    $day = ReportQueries::weekday((int) $n, preg_match(self::WEEK, $text) && isset($weeks['next_week']) ? 'next_week' : '', $weeks, $ctx['today']);
                    if ($day === $ctx['today'] && preg_match(self::NEXT, $text)) $day = '';
                    $pick['date'] = $day !== '' ? $day : gmdate('Y-m-d', strtotime($ctx['today'] . ' 12:00') + (((int) $n - (int) gmdate('w', strtotime($ctx['today'] . ' 12:00')) + 6) % 7 + 1) * 86400);
                } elseif ($passed && !preg_match(self::WEEK, $text)) {
                    // "Last Wednesday" is the latest one before today, unless a week is named.
                    [$day] = self::day(['weekday' => $pick['weekday']], ['today' => gmdate('Y-m-d', strtotime($ctx['today'] . ' 12:00') - 86400)] + $ctx);
                    if ($day !== '') $pick['date'] = $day;
                }
            }
            // "Thursday" with no week said is the latest one: "this week", which the AI has to fill in, may still have it to come.
            if (isset($pick['weekday']) && !isset($pick['date']) && ($pick['period'] ?? '') === 'this_week' && !preg_match(self::WEEK, $text)
                && (!in_array($q, ['schedule_people', 'schedule_changes'], true) || preg_match(self::WAS, $text) || self::passed($text))) unset($pick['period']);
            [$day, $bad] = self::day($pick, $ctx);
            if ($bad) return ['pick' => $pick, 'notes' => [], 'problem' => 'day'];
            if ($day !== '') { $pick['period'] = 'custom'; $pick['start'] = $day; $pick['end'] = $day; }
            unset($pick['date'], $pick['weekday']);
        }
        // The period in the question's own words, when it names one and only one ("this week" picked as last week).
        foreach (['this_week', 'last_week'] as $p) {
            $w = $ctx['ranges'][$p] ?? null;
            if ($w && ($pick['period'] ?? '') === 'custom' && ($pick['start'] ?? '') === $w[0] && $w[0] !== $w[1] && in_array($pick['end'] ?? '', [$w[1], min($w[1], $ctx['today'])], true) && $pick['end'] !== $w[0]) $pick['period'] = $p;
        }
        foreach ([['today', 'yesterday'], ['this_week', 'last_week'], ['this_month', 'last_month']] as $pair) {
            if (!in_array($pick['period'] ?? '', $pair, true) || ($pick['compare'] ?? 'none') !== 'none' || isset($pick['date']) || isset($pick['weekday'])) continue;
            $named = array_keys(array_filter(self::PERIOD_WORDS, static function (string $re) use ($text): bool { return (bool) preg_match('/(?:^|\s)(?:' . $re . ')(?=$|[\s؟?.,،!])/u', $text); }));
            if (count($named) === 1 && in_array($named[0], $pair, true) && !preg_match('/(?:^|\s)' . self::NOT_THE_PERIOD . '\s+(?:' . self::PERIOD_WORDS[$named[0]] . ')/u', $text)) $pick['period'] = $named[0];
            break;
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
        if (isset($pick['place']) && (in_array(ReportQueries::normaliseName($pick['place']), self::NO_PLACE, true)
            || ReportQueries::normaliseName($pick['place']) === ReportQueries::normaliseName((string) ($pick['employee_name'] ?? '')))) unset($pick['place']);
        // A day or a period written where the place goes ("last Wednesday") is not a place.
        if (isset($pick['place']) && preg_match('/^(?:يوم\s+)?(?:' . implode('|', self::DAY_WORDS) . '|' . implode('|', self::PERIOD_WORDS) . ')(?=$|\s)/u', ReportQueries::normaliseName($pick['place']))
            && self::place($pick['place'], $departments + $teams, false) === '') unset($pick['place']);
        if (isset($pick['place'])) {
            $chosen = isset($pick['department']) || isset($pick['team']);
            $name = (string) ($departments[$pick['department'] ?? ''] ?? $teams[$pick['team'] ?? ''] ?? '');
            if (isset($pick['team']) && !isset($pick['department']) && self::place($pick['place'], array_intersect_key($teams, [$pick['team'] => 1]), false) !== '') {
                // The team that was chosen has exactly this name: not also the department of the same name.
            } elseif ($chosen && (self::kin($pick['place'], $name) || self::kin($name, $pick['place']))) {
                if (!self::same($pick['place'], $name)) $notes[] = 'near_place';   // "IT" for "IT Business Analysis"
            } elseif (($ref = self::place($pick['place'], $departments, false)) !== '') $pick['department'] = $ref;
            elseif (($ref = self::place($pick['place'], $teams, false)) !== '') $pick['team'] = $ref;
            elseif (!$chosen && (($ref = self::place($pick['place'], $departments)) !== '')) { $pick['department'] = $ref; $notes[] = 'near_place'; }
            elseif (!$chosen && (($ref = self::place($pick['place'], $teams)) !== '')) { $pick['team'] = $ref; $notes[] = 'near_place'; }
            // Refused by validate() as outside what they see, never answered for everyone, nor for another department than a well-known one named.
            elseif (!$chosen || self::known($pick['place'])) { unset($pick['team']); $pick['department'] = $pick['place']; }
            else $notes[] = 'near_place';
        }
        unset($pick['place']);
        // A manager's reports are one department: "which department" is answered for it.
        if (($pick['group_by'] ?? '') === 'department' && empty($ctx['admin'])) { $pick['group_by'] = 'none'; if (substr($q, -7) === '_totals') $notes[] = 'own_department'; }
        return ['pick' => $pick, 'notes' => $notes, 'problem' => ''];
    }

    private static function bare(string $s): string
    {
        $s = (string) preg_replace('/^(?:قسم|اداره|فريق|department|team|the)\s+|\s+(?:department|team|dept)$/u', '', ReportQueries::normaliseName($s));
        return trim((string) preg_replace('/^ال\s*(?=[a-z])/u', '', trim($s)));   // "الـ IT"
    }

    /** Whether two names are the same department: the same words, or words for the same one. */
    private static function same(string $a, string $b): bool
    {
        [$a, $b] = [self::bare($a), self::bare($b)];
        if ($a === $b) return true;
        foreach (self::SAME as $words) if (in_array($a, $words, true) && in_array($b, $words, true)) return true;
        return false;
    }

    /** Whether a department's name has the word written, or another word for it, as a whole word ("HR" in "HR & Admin"). */
    private static function kin(string $written, string $name): bool
    {
        $w = self::bare($written);
        $n = ' ' . trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', self::bare($name))) . ' ';
        if ($w === '' || trim($n) === '') return false;
        $all = [$w];
        foreach (self::SAME as $words) if (in_array($w, $words, true)) $all = array_merge($all, $words);
        foreach ($all as $x) if (mb_strpos($n, ' ' . $x . ' ') !== false || mb_strpos($n, ' و' . $x . ' ') !== false) return true;   // "المبيعات والتسويق"
        return false;
    }

    /** A department name everyone knows ("Marketing"), so one that is not in the list is not another one. */
    private static function known(string $written): bool
    {
        foreach (self::SAME as $words) if (in_array(self::bare($written), $words, true)) return true;
        return false;
    }

    /** The reference of a department or team written as a name; '' when none or several; with $near also by a part of one name. @param array<string,string> $list ref => name */
    public static function place(string $written, array $list, bool $near = true): string
    {
        $w = self::bare($written);
        if ($w === '') return '';
        $hits = [];
        foreach ($list as $ref => $name) if (self::bare($name) === $w) $hits[] = (string) $ref;
        if (count($hits) === 1) return $hits[0];
        foreach (self::SAME as $words) {
            if (!in_array($w, $words, true)) continue;
            $hits = [];
            foreach ($list as $ref => $name) if (in_array(self::bare($name), $words, true)) $hits[] = (string) $ref;
            if (count($hits) === 1) return $hits[0];
        }
        // A part of one name only ("Analysis" for "IT Business Analysis"), of three letters or more unless everyone knows it ("IT").
        if (!$near || (mb_strlen($w) < 3 && !self::known($w))) return '';
        $hits = [];
        foreach ($list as $ref => $name) if (self::kin($w, $name)) $hits[] = (string) $ref;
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
            foreach (self::WORDS as $k => $re) {
                if (preg_match('/' . $re . '/u', $text)) { $m = $k; break; }
            }
            if (!in_array($q, ['attendance_people', 'attendance_totals', 'leave_people', 'leave_totals'], true) && !in_array($m, $own, true)) $m = '';   // "overdue requests" is not lateness
            // Lists of requests and the plan have a plain first meaning ("all", "office"); attendance and leave have none.
            if ($m === '' && !in_array($q, ['attendance_people', 'attendance_totals', 'leave_people', 'leave_totals'], true)) return [$q, $own[0]];
            if ($m === '') return [$q, null];
        }
        if ($q === 'attendance_trend' && isset(['attended' => 1, 'commitment_rate' => 1, 'punctuality_rate' => 1][$m])) return [$q, $m === 'attended' ? 'present' : 'rate'];   // day by day has its own columns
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
        // What happened is not in the future: "who worked from home on Sunday" picked as next Sunday.
        if ((preg_match(self::WAS, $text) || self::passed($text)) && !preg_match(self::NEXT, $text)) {
            // Only a day named by its weekday: a date the question writes, or tomorrow, stays.
            if (isset($pick['date']) && $pick['date'] > $ctx['today'] && preg_match('/(?:^|\s)(?:' . implode('|', self::DAY_WORDS) . ')(?=$|[\s؟?.,،!])/u', $text) && !preg_match('/(?<![\p{L}\d])\d+(?![\p{L}\d])|بكره|بكرا|غدا|tomorrow|bokra/u', $text) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $pick['date'])) {
                $pick['weekday'] = ReportQueries::WEEKDAYS[(int) gmdate('w', (int) strtotime($pick['date'] . ' 12:00'))];
                unset($pick['date'], $pick['period']);
            } elseif (isset($pick['weekday']) && ($pick['period'] ?? '') === 'next_week') unset($pick['period']);
        }
        // "Last Sunday" is the latest one before today, as for attendance.
        if (isset($pick['weekday']) && !isset($pick['date']) && self::passed($text) && !preg_match(self::WEEK, $text)) {
            [$day] = self::day(['weekday' => $pick['weekday']], ['today' => gmdate('Y-m-d', strtotime($ctx['today'] . ' 12:00') - 86400)] + $ctx);
            if ($day !== '') { $pick['date'] = $day; unset($pick['weekday']); }
        }
        // The plan of a weekday with no week said is the coming one: "this week", filled in by the AI, would be the one that passed.
        if (isset($pick['weekday']) && !isset($pick['date']) && ($pick['period'] ?? '') !== 'next_week' && !preg_match(self::WEEK, $text) && !preg_match(self::PASSED, $text)) unset($pick['period']);
        // "Who was in the office on Sunday" is the Sunday that passed.
        if (isset($pick['weekday']) && !isset($pick['date']) && !isset($pick['period']) && preg_match(self::WAS, $text)) {
            [$day] = self::day($pick, $ctx);
            if ($day !== '') { $pick['date'] = $day; unset($pick['weekday']); }
        }
        return [$q, $pick];
    }

    /**
     * A condition is both halves; the missing half is read from the question. "How many employees ..." is a list of people, whose size is
     * the answer. What cannot be read is a problem, never dropped in silence. @param array<string,mixed> $pick @return array{0:array<string,mixed>,1:string}
     */
    private static function condition(array $pick, string $q, string $text, bool $who): array
    {
        $op = (string) ($pick['op'] ?? '');
        $v = $pick['value'] ?? null;
        // "Who was absent" picked as "more than once": no number and no comparison is written.
        if ($op === 'gt' && $v === 1 && !preg_match('/\d/', $text) && self::number($text) === null && self::comparison($text) === '') $v = $pick['value'] = 0;
        if ($op !== '' && $v === null) {
            $v = self::number($text);
            if ($v === null && $op === 'gt' && $who && self::comparison($text) === '') $v = 0;
            if ($v === null) return [$pick, 'condition'];
            $pick['value'] = $v;
        } elseif ($op === '' && $v !== null) {
            unset($pick['value']);
            if ($v > 0 && self::number($text) === $v && ($pick['limit'] ?? null) !== $v) {
                $pick['value'] = $v;
                $pick['op'] = $op = self::comparison($text) ?: 'eq';
            }
        }
        if (substr($q, -7) === '_people' || in_array($q, ['schedule_vs_attendance', 'requests_overdue'], true)) return [$pick, ''];
        if (in_array($q, ['attendance_totals', 'leave_totals', 'requests_totals'], true)) {
            $grouped = ($pick['group_by'] ?? 'none') !== 'none';
            $asked = $op !== '' && !($op === 'gt' && $pick['value'] === 0);
            if (!$grouped && preg_match(self::HOW_MANY_PEOPLE, $text) && ($asked || ($pick['metric'] !== 'worked_minutes' && substr((string) $pick['metric'], -5) !== '_rate'))) {
                $pick['query'] = substr($q, 0, -7) . '_people';
                if ($op === '') { $pick['op'] = 'gt'; $pick['value'] = 0; }
                return [$pick, ''];
            }
            if ($asked) return [$pick, $grouped ? '' : 'condition'];   // groups are filtered by it
        }
        unset($pick['op'], $pick['value']);
        return [$pick, ''];
    }

    /**
     * "Committed" is one measure (3.31.212), whatever near one was picked, and "not committed" is its other end, never "the most" of it.
     * Not when it is the name of a department, or another measure is asked for beside it. @param array<string,mixed> $pick
     * @param array<int|string,string> $names departments and teams @return array{0:string,1:array<string,mixed>}
     */
    private static function committed(string $q, array $pick, string $text, bool $who, array $names): array
    {
        $c = '(?:' . self::COMMITTED . ')';
        foreach ($names as $n) if (preg_match('/' . $c . '/u', self::bare($n))) $text = str_replace(self::bare($n), ' ', $text);
        $text = (string) preg_replace('/(?:قسم|اداره|فريق|department|team)\s+' . $c . '|' . $c . '\s+(?:department|team)\b/u', ' ', $text);
        if (!preg_match('/' . $c . '/u', $text)) return [$q, $pick];
        $m = (string) ($pick['metric'] ?? '');
        $v = $pick['value'] ?? null;
        $condition = $v !== null && !(($pick['op'] ?? 'gt') === 'gt' && $v === 0);
        if ($m === 'attendance_rate' && preg_match('/نسبه\s+(?:ال)?حضور|attendance\s+(?:rate|percentage)|nesbet\s+(?:el\s?)?7od/u', $text)) return [$q, $pick];   // named itself
        $rates = ['', 'commitment_rate', 'punctuality_rate', 'attendance_rate', 'attended'];
        if (!in_array($m, $rates, true) && ($condition || (isset(self::WORDS[$m]) && preg_match('/' . self::WORDS[$m] . '/u', $text)))) return [$q, $pick];
        $times = (bool) preg_match('/' . self::WORDS['punctuality_rate'] . '|م(?:ي)?عاد|موعد|مواعيد|في\s+الوقت(?!\s+(?:الحالي|ده))|\bon\s?time\b|m[ai]?3ad|mawa3/u', $text);
        $pick['metric'] = $times ? 'punctuality_rate' : 'commitment_rate';

        $not = (bool) preg_match('/(?:^|\s)(?:مش|(?:ال)?غير|مو|ما\s*كان\p{L}*|م(?:ا)?كا?ن\p{L}*ش|ليس\p{L}*|لا|عدم|عديم\p{L}*|not|isn.?t|aren.?t|wasn.?t|weren.?t|lacks?|msh|mesh|mish|mosh|mush)\s+(?:very\s+|so\s+|really\s+)?(?:ال)?' . $c . '|\buncommitted\b/u', $text);
        $least = (bool) preg_match('/اقل(?!\s+من)|اسو[اء]?(?=\s)|اضعف|قليل\p{L}*|\b(?:least|lowest|worst|weakest|a2al)\b|\bless(?!\s+than)\b/u', $text);
        $most = (bool) preg_match('/اك[تث]ر(?!\s+من)|اعلي|احسن|افضل|\b(?:most|highest|best|aktar)\b/u', $text);
        // Taken away only when the question writes no number and no comparison ("aktar" alone is a ranking).
        if ($condition && !preg_match('/\d/', $text) && self::comparison((string) preg_replace('/\b(?:aktar|a2al)\b(?!\s+m[ei]n)/u', '', $text)) === '') $condition = false;
        if (!$condition) {
            unset($pick['op'], $pick['value']);
            if (($pick['group_by'] ?? 'none') === 'none' && !isset($pick['employee_name']) && preg_match(self::HOW_MANY_PEOPLE, $text)) {
                // How many are, or are not: a count, so everyone is listed.
                unset($pick['limit']);
                return ['attendance_people', ($not ? ['op' => 'lt'] : ['op' => 'eq']) + ['value' => 100] + $pick];
            }
        } elseif ($q === 'attendance_totals' && $who && ($pick['group_by'] ?? 'none') === 'none') $q = 'attendance_people';
        // The end asked for, when the question says it; else the one that was picked.
        if ($not || $least) $pick['sort'] = $not && $least && !$most ? 'desc' : 'asc';
        elseif ($most || !isset($pick['sort'])) $pick['sort'] = 'desc';
        if ($condition) return [$q, $pick];
        $person = $who || (($most || $not || $least) && preg_match('/(?:^|\s)(?:واحد|حد|شخص|موظف\p{L}*|(?:ال)?موظفين|ناس|الناس)(?=$|[\s؟?.,،!])|\b(?:employees?|person|people|staff|wa7ed)\b/u', $text));
        if ($person && ($pick['group_by'] ?? 'none') === 'none' && !isset($pick['employee_name']) && ($pick['compare'] ?? 'none') === 'none') {
            $q = 'attendance_people';
            $one = preg_match('/(?:اك[تث]ر|اقل|اسوا|اسوء|احسن|افضل)\s+(?:واحد|حد|موظف|شخص)(?=$|\s)|\bthe\s+(?:most|least|worst|best)\b/u', $text);
            if (!isset($pick['limit']) || (!$one && $pick['limit'] === 1)) $pick['limit'] = $one ? 1 : 5;
        }
        return [$q, $pick];
    }

    /** Time is kept in minutes: "more than 40 hours" is 2400, unless that was already picked. @param array<string,mixed> $pick @return array<string,mixed> */
    private static function hours(array $pick, string $text): array
    {
        $v = $pick['value'] ?? null;
        if (!in_array($pick['metric'] ?? '', ['worked_minutes', 'late_minutes', 'early_minutes'], true) || !is_int($v) || $v < 1) return $pick;
        if (preg_match('/(?<!\d)' . $v . '\s*(?:ساع(?:ه|ات)|hours?|hrs?|sa3a\w*)(?=$|[\s؟?.,،!])/u', $text) || ($v === 1 && preg_match('/(?:^|\s)ساعه(?=$|[\s؟?])|\b(?:an|one)\s+hour\b/u', $text)) || ($v === 2 && preg_match('/ساعتين|\btwo\s+hours\b/u', $text))) $pick['value'] = $v * 60;
        return $pick;
    }

    /** The comparison the question writes, '' when none; the negated forms first. */
    private static function comparison(string $text): string
    {
        foreach ([
            'lte' => '\b(?:no|not)\s+more\s+than|(?:مش|لا|ما)\s*(?:ي?زيد\p{L}*\s+)?(?:عن\s+)?اك[تث]ر\s+من|(?:ما\s*|لا\s+)[يت]زيد\p{L}*\s+عن|علي\s+الاك[تث]ر|بالك[تث]ير|بحد\s+اقصي|\bat\s+most\b|او\s+اقل|\bor\s+(?:less|fewer)\b',
            'gte' => '\b(?:no|not)\s+(?:less|fewer)\s+than|مش\s+اقل\s+من|علي\s+الاقل|\bat\s+least\b|\bor\s+more\b|(?:او\s+|ف)اك[تث]ر',
            'gt' => 'اك[تث]ر\s+من|فوق|\babove\b|\bmore\s+than\b|\bover\b|\baktar\b',
            'lt' => 'اقل\s+من|تحت|\bbelow\b|\b(?:fewer|less)\s+than\b|\bunder\b|\ba2al\b',
        ] as $op => $re) if (preg_match('/(?:' . $re . ')/u', $text)) return $op;
        return '';
    }

    /** The one number the question writes, in digits or words; null when none or several. */
    private static function number(string $text): ?int
    {
        preg_match_all('/(?<![\d\p{L}])\d{1,4}(?![\d\p{L}])/u', $text, $m);
        $found = array_map('intval', $m[0]);
        foreach ([2 => 'مرتين|يومين|twice|marretein|yomein', 1 => 'مره\s+واحده|once', 3 => 'تلات|ثلاث|three', 4 => 'اربع|four', 5 => 'خمس|five', 10 => 'عشر|ten'] as $n => $re)
            if (preg_match('/(?:^|\s)(?:' . $re . ')(?=\s+(?:مرات|ايام|times|days)|' . ($n < 3 ? '$|[\s؟?.,،!]' : '\s+(?:مرات|ايام|times|days)') . ')/u', $text)) $found[] = $n;
        return count(array_unique($found)) === 1 ? $found[0] : null;
    }

    /** Whether a day "that passed" is said (not "the month that passed"). */
    private static function passed(string $text): bool
    {
        return (bool) preg_match(self::PASSED, (string) preg_replace(self::LAST_LONG, '', $text));
    }

    /** @param array<string,mixed> $pick @param array<string,mixed> $ctx */
    private static function whichDay(array $pick, array $ctx, string $text): bool
    {
        $n = (int) gmdate('w', strtotime($ctx['today'] . ' 12:00'));
        if (strtolower((string) ($pick['weekday'] ?? '')) !== ReportQueries::WEEKDAYS[$n] && ($pick['date'] ?? $pick['start'] ?? '') !== $ctx['today']) return false;
        return preg_match('/(?:^|\s)(?:' . self::DAY_WORDS[$n] . ')(?=$|[\s؟?.,،!])/u', $text)
            && !preg_match(self::PASSED, $text) && !preg_match(self::NEXT, $text) && !preg_match(self::MANY_DAYS, $text) && !preg_match(self::WEEK, $text)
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
