<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Employees\AddImportPlan as P;

/** Adding new employees from a file (3.32.7): what the plan makes of the rows. */
final class AddImportPlanTest extends TestCase
{
    /** @param array<string,mixed> $over @return array<string,mixed> */
    private function plan(array $rows, array $over = []): array
    {
        return P::build($rows, $over + [
            'people' => [
                (object) ['id' => '1', 'name' => 'Mona Adel', 'name_ar' => 'منى عادل', 'domain_name' => 'mona', 'email' => 'mona@x.test', 'active' => '1'],
                (object) ['id' => '2', 'name' => 'Ali Said', 'name_ar' => null, 'domain_name' => 'ali.1', 'email' => 'ali1@x.test', 'active' => '1'],
                (object) ['id' => '3', 'name' => 'Ali Said', 'name_ar' => null, 'domain_name' => 'ali.2', 'email' => '', 'active' => '1'],
                (object) ['id' => '4', 'name' => 'Old Timer', 'name_ar' => null, 'domain_name' => 'old', 'email' => 'old@x.test', 'active' => '0'],
            ],
            'departments' => [10 => 'Finance', 11 => 'الإدارة المالية'], 'shifts' => [5 => 'Morning', 6 => 'Night', 7 => 'night'], 'titles' => false, 'title_required' => false, 'today' => '2026-12-29',
            'email_ok' => static function (string $e): bool { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); },
        ]);
    }

    /** @return array<int,string> row => code */
    private function codes(array $plan): array
    {
        return array_column($plan['problems'], 'code', 'row');
    }

    public function testEveryHeaderIsWrittenAsItIsLookedUp(): void
    {
        $seen = [];
        foreach (P::COLUMNS as $field => $names) foreach ($names as $n) {
            $this->assertSame($n, P::fold($n), 'a header that fold() changes is never found');
            $this->assertArrayNotHasKey($n, $seen, 'one header, one column');
            $seen[$n] = $field;
        }
    }

    public function testTheArabicHeadersOfTheTemplateAreKnown(): void
    {
        $po = (string) file_get_contents(dirname(__DIR__, 2) . '/workforce-one/languages/workforce-one-ar.po');
        foreach (['name' => 'Name', 'email' => 'Email', 'domain' => 'Domain name', 'title' => 'Job title', 'department' => 'Department', 'manager' => 'Manager', 'shift' => 'Shift',
            'attendance' => 'Attendance tracking', 'name_ar' => 'Name in Arabic', 'gender' => 'Gender', 'hire_date' => 'Hiring date'] as $field => $en) {
            $this->assertContains(P::fold($en), P::COLUMNS[$field]);
            $this->assertSame(1, preg_match('/^(?:#.*\n)*msgid "' . $en . '"\nmsgstr "([^"]+)"/m', $po, $m), $en);
            $this->assertContains(P::fold($m[1]), P::COLUMNS[$field], $en . ' in Arabic');
        }
    }

    public function testAFullRow(): void
    {
        $p = $this->plan([["\xEF\xBB\xBFName *", 'E-mail', 'Domain_Name', 'DEPARTMENT', 'Manager', 'Shift', 'Attendance', 'Name in Arabic', 'Gender', 'Hiring date', 'Phone'],
            ["  Sara\u{00A0} Hassan ", "\u{200F}sara@x.test", 'sara.h', 'الاداره الماليه', 'منى عادل', 'morning', 'لا', 'سارة حسن', 'أنثى', '٢٠٢١-٠٣-٠١', '010']]);
        $this->assertNull($p['error']);
        $this->assertSame(['Phone'], $p['ignored']);
        $this->assertSame([], $p['problems']);
        $r = $p['people'][0];
        $this->assertSame([2, 'Sara Hassan', 'sara.h', 'sara@x.test', null, 11, 5, 0, 1, 0], [$r['row'], $r['name'], $r['domain_name'], $r['email'], $r['job_title'], $r['department_id'], $r['default_shift_id'], $r['attendance_enabled'], $r['manager'], $r['manager_row']]);
        $this->assertSame(['name_ar' => 'سارة حسن', 'gender' => 'female', 'hire_date' => '2021-03-01'], $r['details']);
    }

    public function testFilesThatCannotBeUsed(): void
    {
        $this->assertSame('empty', $this->plan([])['error']);
        $this->assertSame('empty', $this->plan([['Name', 'Email'], ['', ' '], []])['error']);
        $this->assertSame('columns', $this->plan([['Name', 'Domain name'], ['A', 'a']])['error']);
        $this->assertSame('column_twice', $this->plan([['Name', 'الاسم', 'Email'], ['A', 'A', 'a@x.test']])['error']);
        $rows = [['Name', 'Email']];
        for ($i = 0; $i < P::MAX_ROWS; $i++) $rows[] = ['P' . $i, 'p' . $i . '@x.test'];
        $rows[] = ['', ''];
        $this->assertCount(P::MAX_ROWS, $this->plan($rows)['people'], 'an empty row is not counted');
        $rows[] = ['One more', 'more@x.test'];
        $this->assertSame('too_many', $this->plan($rows)['error']);
    }

    public function testWhoIsInTheCompanyAlready(): void
    {
        $p = $this->plan([['Name', 'Email', 'Domain name'],
            ['MONA ADEL', 'MONA@x.test', ''], ['mona adel', 'new@x.test', 'Mona'], ['Mona Adel', 'mona@x.test', 'other'],
            ['Someone Else', 'mona@x.test', 'else'], ['Someone Else', 'else@x.test', 'mona'], ['Someone Else', 'mona@y.test', ''],
            ['Old Timer', 'old@x.test', ''], ['New Person', 'np@x.test', 'old']]);
        $this->assertSame([2, 3, 4], array_column($p['existing'], 'row'));
        $this->assertSame([5 => 'email_used', 6 => 'domain_used', 7 => 'domain_needed', 8 => 'archived', 9 => 'domain_archived'], $this->codes($p));
        $this->assertSame([], $p['people']);
    }

    public function testTheSamePersonTwiceInTheFile(): void
    {
        $p = $this->plan([['Name', 'Email', 'Domain name'], ['A', 'a@x.test', ''], ['A', 'A@X.test', 'a2'], ['B', 'b@x.test', 'A'], ['C', 'a@y.test', '']]);
        $this->assertSame([3 => 'email_twice', 4 => 'domain_twice', 5 => 'domain_needed'], $this->codes($p));
        $this->assertSame([2], array_column($p['people'], 'row'));
    }

    public function testManagersComeBeforeTheirPeople(): void
    {
        $p = $this->plan([['Name', 'Email', 'Manager'], ['A', 'a@x.test', 'B'], ['B', 'b@x.test', 'c@x.test'], ['C', 'c@x.test', 'mona'], ['D', 'd@x.test', '']]);
        $this->assertSame([], $p['problems']);
        $at = array_flip(array_column($p['people'], 'row'));
        $this->assertTrue($at[4] < $at[3] && $at[3] < $at[2]);
        $by = array_column($p['people'], null, 'row');
        $this->assertSame([3, 4, 0, 1], [$by[2]['manager_row'], $by[3]['manager_row'], $by[4]['manager_row'], $by[4]['manager']]);
    }

    public function testManagersThatCannotBeUsed(): void
    {
        $p = $this->plan([['Name', 'Email', 'Manager'], ['A', 'a@x.test', 'Ali Said'], ['B', 'b@x.test', 'ali.2'], ['C', 'c@x.test', 'Old Timer'], ['D', 'd@x.test', 'nobody'], ['E', 'e@x.test', 'E'],
            ['F', 'f@x.test', 'G'], ['G', 'g@x.test', 'H'], ['H', 'h@x.test', 'F'], ['I', 'i@x.test', 'F'], ['J', 'bad', ''], ['K', 'k@x.test', 'J'], ['L', 'l@x.test', 'K']]);
        $this->assertSame([2 => 'manager_many', 4 => 'manager_archived', 5 => 'manager_unknown', 6 => 'manager_self', 7 => 'manager_loop', 8 => 'manager_loop', 9 => 'manager_loop', 10 => 'manager_row',
            11 => 'email_bad', 12 => 'manager_row', 13 => 'manager_row'], $this->codes($p));
        $this->assertSame([3], array_column($p['people'], 'row'));
        $this->assertSame(['7', '11', '12'], array_values(array_column(array_filter($p['problems'], static function ($x) { return $x['code'] === 'manager_row'; }), 'value')));
    }

    public function testAManagerWhoIsInTheFileAndTheCompany(): void
    {
        $p = $this->plan([['Name', 'Email', 'Manager'], ['Mona Adel', 'mona@x.test', ''], ['A', 'a@x.test', 'Mona Adel']]);
        $this->assertSame([], $p['problems'], 'one person, not two');
        $this->assertSame(1, $p['people'][0]['manager']);
    }

    public function testANamesakeIsNeverTakenForARefusedManager(): void
    {
        $head = ['Name', 'Email', 'Manager'];
        $p = $this->plan([$head, ['Mona Adel', 'bad', ''], ['Omar', 'omar@x.test', 'Mona Adel']]);
        $this->assertSame([2 => 'email_bad', 3 => 'manager_many'], $this->codes($p), 'the one in the company is another person');
        $p = $this->plan([$head, ['Sami', 'bad', ''], ['Sami', 'sami@x.test', ''], ['Omar', 'omar@x.test', 'Sami']]);
        $this->assertSame([2 => 'email_bad', 4 => 'manager_many'], $this->codes($p));
        $p = $this->plan([$head, ['Sami', 'sami@x.test', ''], ['Sami', 'sami@x.test', ''], ['Omar', 'omar@x.test', 'Sami']]);
        $this->assertSame([3 => 'email_twice'], $this->codes($p), 'the same person written twice is one manager');
    }

    public function testAnotherPersonWithTheSameEmailIsNotTheEmployee(): void
    {
        $p = $this->plan([['Name', 'Email', 'Domain name', 'Manager'], ['Sara Nabil', 'mona@x.test', '', ''], ['Omar', 'omar@x.test', '', 'Sara Nabil'], ['M. Adel', 'mona@x.test', 'mona', ''], ['Ola', 'ola@x.test', '', 'M. Adel']]);
        $this->assertSame([2 => 'email_used', 3 => 'manager_row', 5 => 'manager_unknown'], $this->codes($p));
        $this->assertSame([['row' => 4, 'name' => 'M. Adel', 'employee' => 'Mona Adel (mona)']], $p['existing'], 'shown under both names');
        $this->assertSame([], $p['people']);
    }

    public function testValuesThatCannotBeUsed(): void
    {
        $p = $this->plan([['Name', 'Email', 'Department', 'Shift', 'Attendance tracking', 'Gender', 'Hiring date', 'Name in Arabic'],
            ['A', 'a@x.test', 'Sales'], ['B', 'b@x.test', '', 'Evening'], ['C', 'c@x.test', '', 'NIGHT'], ['D', 'd@x.test', '', '', 'maybe'], ['E', 'e@x.test', '', '', '', 'x'], ['F', 'f@x.test', '', '', '', '', '2026-02-30'],
            ['G', 'g@x.test', '', '', '', '', '2026-12-30'], ['H', 'h@x.test', '', '', '', '', '', str_repeat('ا', 191)], [str_repeat('n', 191), 'i@x.test'], ['', 'j@x.test'], ['K', '']]);
        $this->assertSame([2 => 'department_unknown', 3 => 'shift_unknown', 4 => 'shift_many', 5 => 'attendance_bad', 6 => 'bad_gender', 7 => 'bad_date', 8 => 'future_date', 9 => 'name_ar_long', 10 => 'too_long',
            11 => 'name_missing', 12 => 'email_missing'], $this->codes($p));
    }

    public function testJobTitles(): void
    {
        $rows = [['Name', 'Email', 'Job title'], ['A', 'a@x.test', 'Baker'], ['B', 'b@x.test', '']];
        $p = $this->plan($rows);
        $this->assertSame([['Job title'], [null, null]], [$p['ignored'], array_column($p['people'], 'job_title')], 'the chart is off: the column is not used, and says so');
        $p = $this->plan($rows, ['titles' => true]);
        $this->assertSame(['Baker', ''], array_column($p['people'], 'job_title'));
        $p = $this->plan($rows, ['titles' => true, 'title_required' => true]);
        $this->assertSame([3 => 'title_missing'], $this->codes($p));
        $this->assertSame([2 => 'title_long'], $this->codes($this->plan([$rows[0], ['A', 'a@x.test', str_repeat('t', 121)]], ['titles' => true])));
    }
}
