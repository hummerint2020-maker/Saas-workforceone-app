<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Employees\AccountRules;

/** Employee accounts by invitation (3.31.200, docs/tasks/employee-accounts.md §2a). */
final class AccountRulesTest extends TestCase
{
    private const NOBODY = ['email_user' => 0, 'email_user_employee' => false, 'email_user_operator' => false, 'login_taken' => false];

    private function in(array $over = []): array
    {
        return $over + ['mode' => 'invite', 'login' => 'ahmed.samir', 'password' => '', 'link_existing' => false];
    }

    public function testModes(): void
    {
        $this->assertSame('invite', AccountRules::mode('invite'));
        $this->assertSame('existing', AccountRules::mode(''), 'no choice: the old behaviour');
        $this->assertSame('existing', AccountRules::mode('admin'));
        $this->assertTrue(AccountRules::createsUser('invite'));
        $this->assertTrue(AccountRules::createsUser('password'));
        $this->assertFalse(AccountRules::createsUser('existing'));
        $this->assertFalse(AccountRules::createsUser('none'));
    }

    public function testLogin(): void
    {
        foreach (['abc', 'ahmed.samir', 'a_b-c9', str_repeat('a', 60)] as $ok) $this->assertTrue(AccountRules::loginOk($ok), $ok);
        foreach (['ab', 'Ahmed', '.abc', 'abc.', 'a b c', 'ahmed@x', str_repeat('a', 61), ''] as $bad) $this->assertFalse(AccountRules::loginOk($bad), $bad);
        $this->assertSame('ahmed.s', AccountRules::loginFromEmail('Ahmed.S@nile.example'));
        $this->assertSame('a00', AccountRules::loginFromEmail('a@x.io'));
        $this->assertTrue(AccountRules::loginOk(AccountRules::loginFromEmail('_.ok+tag@x.io')));
    }

    public function testCheck(): void
    {
        $this->assertNull(AccountRules::check($this->in(), self::NOBODY));
        $this->assertNull(AccountRules::check($this->in(['mode' => 'existing', 'login' => '']), self::NOBODY), 'old modes are not checked here');
        $this->assertSame('login_bad', AccountRules::check($this->in(['login' => 'A']), self::NOBODY));
        $this->assertSame('login_taken', AccountRules::check($this->in(), ['login_taken' => true] + self::NOBODY));
        $this->assertSame('password_weak', AccountRules::check($this->in(['mode' => 'password', 'password' => 'short-pass1']), self::NOBODY));
        $this->assertNull(AccountRules::check($this->in(['mode' => 'password', 'password' => 'long enough!']), self::NOBODY));
        // The email belongs to a user: never a second account.
        $user = ['email_user' => 9] + self::NOBODY;
        $this->assertSame('email_exists_unlinked', AccountRules::check($this->in(), $user));
        $this->assertNull(AccountRules::check($this->in(['link_existing' => true, 'login' => '']), $user), 'the tick links them; no login needed');
        $this->assertSame('email_user_taken', AccountRules::check($this->in(['link_existing' => true]), ['email_user_employee' => true] + $user));
        $this->assertSame('email_operator', AccountRules::check($this->in(['link_existing' => true]), ['email_user_operator' => true, 'email_user_employee' => true] + $user), 'the support account first');
    }

    public function testResend(): void
    {
        $now = 1_800_000_000;
        $this->assertNull(AccountRules::canResend(null, $now, '2027-01-15'));
        $sent = AccountRules::afterSend(null, $now, '2027-01-15', 3);
        $this->assertSame(['created_by_invite' => 1, 'sent_at' => $now, 'sent_by' => 3, 'day' => '2027-01-15', 'sends_today' => 1, 'accepted_at' => 0, 'failed_at' => 0], $sent);
        $failed = AccountRules::afterFailure($sent, $now + 120);
        $this->assertSame(1, $failed['sends_today'], 'a failed send is not counted');
        $this->assertSame($now, $failed['sent_at']);
        $this->assertNull(AccountRules::canResend($failed, $now + 121, '2027-01-15'), 'resend at once after a failure');
        $this->assertSame('too_soon', AccountRules::canResend($sent, $now + 59, '2027-01-15'));
        $this->assertNull(AccountRules::canResend($sent, $now + 60, '2027-01-15'));
        $five = ['sends_today' => 5] + $sent;
        $this->assertSame('daily_cap', AccountRules::canResend($five, $now + 3600, '2027-01-15'));
        $this->assertNull(AccountRules::canResend($five, $now + 86400, '2027-01-16'), 'a new day');
        $this->assertSame(1, AccountRules::afterSend($five, $now, '2027-01-16', 3)['sends_today']);
        $this->assertSame(6, AccountRules::afterSend($five, $now, '2027-01-15', 3)['sends_today']);
        $this->assertSame('accepted', AccountRules::canResend(['accepted_at' => $now] + $sent, $now + 9999, '2027-01-15'));
    }

    public function testStatus(): void
    {
        $now = 1_800_000_000;
        $sent = AccountRules::afterSend(null, $now - 7200, '2027-01-15', 3);
        $this->assertSame('none', AccountRules::status(0, null, false, $now));
        $this->assertSame('linked', AccountRules::status(5, null, false, $now));
        $this->assertSame('sent', AccountRules::status(5, $sent, true, $now));
        $this->assertSame('expired', AccountRules::status(5, $sent, true, $now + 86400));
        $this->assertSame('expired', AccountRules::status(5, $sent, false, $now), 'the link is gone (used, archived or replaced and cleared)');
        $this->assertSame('accepted', AccountRules::status(5, ['accepted_at' => $now] + $sent, false, $now));
        $this->assertSame('failed', AccountRules::status(5, AccountRules::afterFailure($sent, $now), true, $now));
        $this->assertSame('sent', AccountRules::status(5, AccountRules::afterSend(AccountRules::afterFailure($sent, $now - 10), $now, '2027-01-15', 3), true, $now), 'a later send clears it');
    }
}
