<?php
namespace WorkforceOne\Employees;

use WorkforceOne\Settings\OrgChartSettings;

if (!defined('ABSPATH')) exit;

/**
 * Adding new employees from a file (3.32.7, docs/tasks/employee-import.md): reads the rows and says who would be added, who is already in the
 * company and which rows cannot be added and why, before anything is saved. Columns are found by their header, in English or Arabic, in any order.
 * A row with any wrong value is refused whole; so is a row whose manager is a refused row of the file. Pure: no WordPress calls.
 */
final class AddImportPlan
{
    public const MAX_ROWS = 1000;
    public const NAME_MAX = 190;
    public const TITLE_MAX = 120;

    /** The columns and the headers each is known by, as fold() writes them. The first is the English header of the template. */
    public const COLUMNS = [
        'name'       => ['name', 'employee name', 'full name', 'الاسم', 'اسم الموظف', 'الاسم بالكامل'],
        'email'      => ['email', 'email address', 'e-mail', 'employee email', 'البريد الالكتروني', 'الايميل', 'ايميل', 'البريد'],
        'domain'     => ['domain name', 'domain', 'اسم الدومين', 'الدومين'],
        'title'      => ['job title', 'title', 'المسمي الوظيفي', 'الوظيفه'],
        'department' => ['department', 'الاداره', 'القسم'],
        'manager'    => ['manager', 'direct manager', 'supervisor', 'direct supervisor', 'المدير', 'المدير المباشر', 'المشرف'],
        'shift'      => ['shift', 'default shift', 'الورديه', 'الشيفت'],
        'attendance' => ['attendance tracking', 'attendance', 'متابعه الحضور', 'الحضور'],
        'name_ar'    => ['name in arabic', 'arabic name', 'name ar', 'الاسم بالعربي', 'الاسم العربي'],
        'gender'     => ['gender', 'النوع', 'الجنس'],
        'hire_date'  => ['hiring date', 'hire date', 'تاريخ التعيين', 'تاريخ التعين'],
    ];
    private const YES = ['', 'yes', 'y', 'true', '1', 'enabled', 'نعم', 'ايوه', 'اه'];
    private const NO = ['no', 'n', 'false', '0', 'disabled', 'لا'];

    /**
     * @param list<list<string>> $rows the sheet, the first row being the headers
     * @param array{people:list<object>,departments:array<int,string>,shifts:array<int,string>,titles:bool,title_required:bool,today:string,email_ok:callable(string):bool} $facts
     *        people: every employee (id, name, name_ar, domain_name, email, active); shifts: the active ones; titles: job titles are in use (the organization chart is on)
     * @return array{error:?string,value:string,rows:int,ignored:list<string>,people:list<array<string,mixed>>,existing:list<array{row:int,name:string,employee:string}>,
     *   problems:list<array{row:int,name:string,code:string,value:string}>}
     *   people: managers before the people under them; manager is an employee's id, or manager_row a row of this file (0: neither)
     */
    public static function build(array $rows, array $facts): array
    {
        $out = ['error' => null, 'value' => '', 'rows' => 0, 'ignored' => [], 'people' => [], 'existing' => [], 'problems' => []];
        if (!$rows || !$rows[0]) { $out['error'] = 'empty'; return $out; }
        $known = [];
        foreach (self::COLUMNS as $field => $names) foreach ($names as $n) $known[$n] = $field;
        if (!$facts['titles']) foreach (self::COLUMNS['title'] as $n) unset($known[$n]);
        $cols = [];
        foreach (array_values((array) $rows[0]) as $i => $h) {
            $text = self::clean((string) $h);
            $k = self::fold(str_replace(['*', '_'], ['', ' '], $text));
            if ($k === '') continue;
            if (!isset($known[$k])) { $out['ignored'][] = $text; continue; }
            if (isset($cols[$known[$k]])) { $out['error'] = 'column_twice'; $out['value'] = $text; return $out; }
            $cols[$known[$k]] = $i;
        }
        if (!isset($cols['name'], $cols['email'])) { $out['error'] = 'columns'; return $out; }

        $data = [];
        foreach (array_slice($rows, 1) as $i => $r) {
            $r = array_values((array) $r);
            $cells = [];
            foreach (self::COLUMNS as $field => $_) $cells[$field] = isset($cols[$field]) ? self::clean((string) ($r[$cols[$field]] ?? '')) : '';
            if (implode('', $cells) === '') continue;   // an empty row, also one with only a format or an ignored column
            $data[$i + 2] = $cells;
        }
        $out['rows'] = count($data);
        if (!$data) { $out['error'] = 'empty'; return $out; }
        if (count($data) > self::MAX_ROWS) { $out['error'] = 'too_many'; return $out; }

        // Who is in the company, by domain name, by email and by anything a manager may be named with.
        $byDomain = []; $byEmail = []; $called = []; $company = [];
        foreach ($facts['people'] as $p) {
            $id = (int) $p->id;
            $company[$id] = $p;
            $byDomain[self::fold((string) $p->domain_name)] = $id;
            $e = self::fold((string) $p->email);
            if ($e !== '' && (!isset($byEmail[$e]) || (int) $p->active === 1)) $byEmail[$e] = $id;
            foreach ([$p->domain_name, $p->email, $p->name, $p->name_ar ?? ''] as $v) {
                $v = self::fold((string) $v);
                if ($v !== '') $called[$v]['e' . $id] = true;
            }
        }
        $departments = self::byName($facts['departments']);
        $shifts = self::byName($facts['shifts']);

        $people = []; $refused = []; $rowDomain = []; $rowEmail = [];
        foreach ($data as $line => $c) {
            $refuse = static function (string $code, string $value = '') use (&$out, &$refused, $line, $c): void {
                $out['problems'][] = ['row' => $line, 'name' => $c['name'], 'code' => $code, 'value' => $value];
                $refused[$line] = true;
            };
            $email = $c['email'];
            $eKey = self::fold($email);
            $asked = $c['domain'];
            $domain = $asked !== '' ? $asked : (string) strstr($email, '@', true);
            $dKey = self::fold($domain);
            // Anything a manager cell may call this row, also when it is refused: the refusal then names the row to fix.
            foreach ([$domain, $email, $c['name'], $c['name_ar']] as $v) if ($v !== '') $called[self::fold($v)]['r' . $line] = true;

            $sameEmail = $eKey !== '' ? ($byEmail[$eKey] ?? 0) : 0;
            $sameDomain = $dKey !== '' ? ($byDomain[$dKey] ?? 0) : 0;
            $isName = static function (int $id) use ($company, $c): bool { return $c['name'] !== '' && self::fold((string) $company[$id]->name) === self::fold($c['name']); };
            $is = 0;
            // The same email is not enough: one mailbox may be used by two people. The name says it, or the domain name they wrote.
            if ($sameEmail && ($isName($sameEmail) || ($asked !== '' && $sameDomain === $sameEmail))) $is = $sameEmail;
            elseif (!$sameEmail && $sameDomain && $isName($sameDomain)) $is = $sameDomain;
            if ($is) {
                $who = $company[$is]->name . ' (' . $company[$is]->domain_name . ')';
                if ((int) $company[$is]->active !== 1) { $refuse('archived', $who); continue; }
                $out['existing'][] = ['row' => $line, 'name' => $isName($is) ? '' : $c['name'], 'employee' => $who];
                // Named in this file as this row is: the employee, not a second person. Under another name than the saved one it names nobody.
                foreach ([$domain, $email, $c['name'], $c['name_ar']] as $v) {
                    if ($v === '') continue;
                    unset($called[self::fold($v)]['r' . $line]);
                    if ($isName($is)) $called[self::fold($v)]['e' . $is] = true;
                }
                continue;
            }

            if ($c['name'] === '') { $refuse('name_missing'); continue; }
            if (self::length($c['name']) > self::NAME_MAX || self::length($email) > self::NAME_MAX || self::length($domain) > self::NAME_MAX) { $refuse('too_long'); continue; }
            if ($email === '') { $refuse('email_missing'); continue; }
            if (!($facts['email_ok'])($email)) { $refuse('email_bad', $email); continue; }
            if ($sameEmail) { $refuse('email_used', (string) $company[$sameEmail]->name); continue; }
            if (isset($rowEmail[$eKey])) {
                $refuse('email_twice', (string) $rowEmail[$eKey]);
                // The same person written twice is one manager, not two.
                if (self::fold($data[$rowEmail[$eKey]]['name']) === self::fold($c['name'])) foreach ([$domain, $email, $c['name'], $c['name_ar']] as $v) if ($v !== '') unset($called[self::fold($v)]['r' . $line]);
                continue;
            }
            if ($sameDomain) { $refuse($asked === '' ? 'domain_needed' : ((int) $company[$sameDomain]->active === 1 ? 'domain_used' : 'domain_archived'), $asked === '' ? $domain : (string) $company[$sameDomain]->name); continue; }
            if (isset($rowDomain[$dKey])) { $refuse($asked === '' ? 'domain_needed' : 'domain_twice', $asked === '' ? $domain : (string) $rowDomain[$dKey]); continue; }
            $rowEmail[$eKey] = $line;
            $rowDomain[$dKey] = $line;

            if ($facts['titles'] && self::length($c['title']) > self::TITLE_MAX) { $refuse('title_long'); continue; }
            $title = $facts['titles'] ? OrgChartSettings::title($c['title']) : null;
            if ($facts['title_required'] && $title === '') { $refuse('title_missing'); continue; }
            $department = 0;
            if ($c['department'] !== '') {
                $ids = $departments[self::fold($c['department'])] ?? [];
                if (count($ids) !== 1) { $refuse($ids ? 'department_many' : 'department_unknown', $c['department']); continue; }
                $department = $ids[0];
            }
            $shift = 0;
            if ($c['shift'] !== '') {
                $ids = $shifts[self::fold($c['shift'])] ?? [];
                if (count($ids) !== 1) { $refuse($ids ? 'shift_many' : 'shift_unknown', $c['shift']); continue; }
                $shift = $ids[0];
            }
            $track = self::fold($c['attendance']);
            if (!in_array($track, self::YES, true) && !in_array($track, self::NO, true)) { $refuse('attendance_bad', $c['attendance']); continue; }
            $raw = [];
            foreach (EmployeeDetailsRules::FIELDS as $f) if ($c[$f] !== '') $raw[$f] = $f === 'hire_date' ? self::digits($c[$f]) : $c[$f];
            $details = EmployeeDetailsRules::clean($raw, $facts['today'], true);
            if ($details['error'] !== null) {
                $bad = ['too_long' => ['name_ar_long', 'name_ar'], 'bad_gender' => ['bad_gender', 'gender'], 'bad_date' => ['bad_date', 'hire_date'], 'future_date' => ['future_date', 'hire_date']][$details['error']];
                $refuse($bad[0], $bad[0] === 'name_ar_long' ? '' : $c[$bad[1]]);
                continue;
            }
            $people[$line] = ['row' => $line, 'name' => $c['name'], 'domain_name' => $domain, 'email' => $email, 'job_title' => $title, 'department_id' => $department, 'default_shift_id' => $shift,
                'attendance_enabled' => in_array($track, self::NO, true) ? 0 : 1, 'details' => array_filter($details['values'], static function ($v) { return $v !== null; }),
                'manager_text' => $c['manager'], 'manager' => 0, 'manager_row' => 0];
        }

        $out['people'] = self::managers($people, $refused, $called, $company, $out['problems']);
        usort($out['problems'], static function ($a, $b) { return $a['row'] <=> $b['row']; });
        return $out;
    }

    /**
     * Finds each row's manager: an active employee, or a row of the file. Refuses the rows whose manager cannot be used, then the rows under a refused
     * one, and puts managers before the people under them.
     *
     * @param array<int,array<string,mixed>> $people by row
     * @param array<int,bool> $refused rows
     * @param array<string,array<string,bool>> $called what a cell may say => e<employee id> and r<row>
     * @param array<int,object> $company
     * @param list<array{row:int,name:string,code:string,value:string}> $problems
     * @return list<array<string,mixed>>
     */
    private static function managers(array $people, array $refused, array $called, array $company, array &$problems): array
    {
        $refuse = static function (int $line, string $code, string $value) use (&$people, &$refused, &$problems): void {
            $problems[] = ['row' => $line, 'name' => (string) $people[$line]['name'], 'code' => $code, 'value' => $value];
            $refused[$line] = true;
            unset($people[$line]);
        };
        foreach (array_keys($people) as $line) {
            $text = (string) $people[$line]['manager_text'];
            if ($text === '') continue;
            $good = []; $archived = false; $badRow = 0;
            foreach (array_keys($called[self::fold($text)] ?? []) as $ref) {
                $n = (int) substr((string) $ref, 1);
                if ($ref[0] === 'e') { if ((int) $company[$n]->active === 1) $good[] = $ref; else $archived = true; }
                elseif (isset($refused[$n])) $badRow = $badRow ?: $n;
                else $good[] = $ref;
            }
            // Named by a value of their own row and nobody else's.
            if ($good === ['r' . $line]) { $refuse($line, 'manager_self', ''); continue; }
            // Also when the other one is a row that cannot be added: who was meant is not known, and taking the one left over would be a guess.
            if (count($good) > 1 || ($good && $badRow)) { $refuse($line, 'manager_many', $text); continue; }
            if (!$good) { $refuse($line, $badRow ? 'manager_row' : ($archived ? 'manager_archived' : 'manager_unknown'), $badRow ? (string) $badRow : $text); continue; }
            $n = (int) substr($good[0], 1);
            $people[$line][$good[0][0] === 'e' ? 'manager' : 'manager_row'] = $n;
        }
        // A row under a refused row is refused too, to any depth.
        do {
            $again = false;
            foreach (array_keys($people) as $line) {
                $m = (int) $people[$line]['manager_row'];
                if ($m && isset($refused[$m])) { $refuse($line, 'manager_row', (string) $m); $again = true; }
            }
            // Managers first; what is left over is in a circle, or under one.
            $sorted = []; $left = $people;
            do {
                $moved = false;
                foreach ($left as $line => $p) {
                    if ($p['manager_row'] && !isset($sorted[$p['manager_row']])) continue;
                    $sorted[$line] = $p;
                    unset($left[$line]);
                    $moved = true;
                }
            } while ($moved);
            if (!$again && $left) {
                foreach (array_keys($left) as $line) {
                    $at = (int) $line;
                    for ($i = count($left); $i > 0; $i--) { $at = (int) $left[$at]['manager_row']; if ($at === (int) $line) break; }
                    if ($at === (int) $line) $refuse((int) $line, 'manager_loop', '');
                }
                $again = true;
            }
        } while ($again);
        return array_values($sorted);
    }

    /** @param array<int,string> $names @return array<string,list<int>> folded name => ids */
    private static function byName(array $names): array
    {
        $out = [];
        foreach ($names as $id => $n) $out[self::fold((string) $n)][] = (int) $id;
        return $out;
    }

    /** A cell as plain text on one line: no tags, no control or invisible direction characters, single spaces. */
    public static function clean(string $v): string
    {
        $v = (string) preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]+/u', '', $v);
        $v = strip_tags($v); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- a pure class that runs without WordPress (unit tests)
        return trim((string) preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $v));
    }

    /** What two spellings are compared by: small letters, and the Arabic letters people write in more than one way (أ إ آ ا, ى ي, ة ه; no tashkeel or tatweel), as the database compares them. */
    public static function fold(string $v): string
    {
        $v = mb_strtolower(self::clean($v), 'UTF-8');
        $v = (string) preg_replace('/[\x{0640}\x{064B}-\x{0652}\x{0670}]+/u', '', $v);
        return strtr($v, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
    }

    /** Arabic digits as the date rules read them. */
    private static function digits(string $v): string
    {
        return strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    }

    private static function length(string $v): int
    {
        return mb_strlen($v, 'UTF-8');
    }
}
