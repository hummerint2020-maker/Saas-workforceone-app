<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Attendance\BreakRecipients;

/** Long-break alerts reach the company admin (3.31.199, docs/tasks/employee-accounts.md §2b). */
final class BreakRecipientsTest extends TestCase
{
    private const IDS = [
        'ews_manager'       => [11, 12],
        'ews_supervisor'    => [13],
        'ews_administrator' => [14, 11],
        'wfo_company_admin' => [21],
        'administrator'     => [1, 14],
    ];

    public function testOffIsTheOldList(): void
    {
        // Managers' roles, then every Administrator; the company admin is not asked for; a user with two roles once.
        $this->assertSame(['ews_manager', 'ews_supervisor', 'ews_administrator', 'administrator'], BreakRecipients::roles(false, true));
        $this->assertSame([11, 12, 13, 14, 1], BreakRecipients::pick(self::IDS, false, true, [1, 14]));
        $this->assertSame([11, 12, 13, 14, 1], BreakRecipients::pick(self::IDS, false, false));
    }

    public function testOnHostedSendsToTheCompanyAdminNotTheOperator(): void
    {
        $this->assertSame(['ews_manager', 'ews_supervisor', 'ews_administrator', 'wfo_company_admin'], BreakRecipients::roles(true, true));
        // 14 is an EWS Administrator and an Administrator: on a hosted site every Administrator is left out.
        $this->assertSame([11, 12, 13, 21], BreakRecipients::pick(self::IDS, true, true, [1, 14]));
    }

    public function testOnNotHostedKeepsTheAdministrators(): void
    {
        $this->assertSame(['ews_manager', 'ews_supervisor', 'ews_administrator', 'wfo_company_admin', 'administrator'], BreakRecipients::roles(true, false));
        $this->assertSame([11, 12, 13, 14, 21, 1], BreakRecipients::pick(self::IDS, true, false, [1, 14]));
    }

    public function testEmptyAndBadIds(): void
    {
        $this->assertSame([], BreakRecipients::pick([], true, true));
        $this->assertSame([21], BreakRecipients::pick(['wfo_company_admin' => [0, 21, 21]], true, true));
    }
}
