<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Announcements\AnnouncementRules as R;
use WorkforceOne\Announcements\Audience as A;
use WorkforceOne\Announcements\Grants as G;
use WorkforceOne\Announcements\ReadStats as S;
use WorkforceOne\Support\UploadRules;

/** Company announcements: the pure parts (3.31.205, docs/tasks/announcements.md). */
final class AnnouncementsTest extends TestCase
{
    private const NOW = '2026-12-22 10:00:00';

    /** @param array<string,mixed> $x @return array{0:array<string,mixed>,1:string} */
    private function form(array $x, string $level = 'all'): array
    {
        return R::fromPost($x + ['title' => 'New policy', 'body' => 'Two days a week.', 'mode' => 'everyone'], $level, self::NOW);
    }

    public function testFormTextAndDates(): void
    {
        [$f, $e] = $this->form(['title' => "  New \n policy ", 'body' => "One\r\n\r\n\r\n\r\n\r\nTwo\x07\u{202E}"]);
        $this->assertSame('', $e);
        $this->assertSame('New policy', $f['title'], 'one line');
        $this->assertSame("One\n\n\nTwo", $f['body']);
        $this->assertSame('title', $this->form(['title' => " \u{200B} "])[1]);
        $this->assertSame('title', $this->form(['title' => '   '])[1]);
        $this->assertSame('body', $this->form(['body' => "\n \u{200B}\n"])[1]);
        $this->assertSame('long', $this->form(['title' => str_repeat('ب', 151)])[1]);
        $this->assertSame('', $this->form(['title' => str_repeat('ب', 150)])[1], 'letters are counted, not bytes');
        $this->assertSame('long', $this->form(['body' => str_repeat('a', 5001)])[1]);
        $this->assertSame('date', $this->form(['important' => 1, 'confirm_by' => '2026-02-30'])[1]);
        $this->assertSame('date', $this->form(['send_when' => 'later', 'send_at' => ''])[1], 'later needs a time');
        $this->assertSame('send_past', $this->form(['send_when' => 'later', 'send_at' => '2026-12-22T10:00'])[1]);
        [$f, $e] = $this->form(['send_when' => 'later', 'send_at' => '2026-12-23T09:30', 'important' => 1, 'confirm_by' => '2026-12-23', 'show_until' => '2026-12-23', 'new_too' => 1]);
        $this->assertSame(['', '2026-12-23 09:30:00', '2026-12-23', 1], [$e, $f['send_at'], $f['confirm_by'], $f['new_too']]);
        $this->assertSame('confirm_before_send', $this->form(['send_when' => 'later', 'send_at' => '2026-12-24T09:30', 'important' => 1, 'confirm_by' => '2026-12-23'])[1]);
        $this->assertSame('until_before_confirm', $this->form(['important' => 1, 'confirm_by' => '2026-12-30', 'show_until' => '2026-12-29'])[1]);
        $this->assertSame('until_before_confirm', $this->form(['show_until' => '2026-12-21'])[1], 'already gone');
        $this->assertSame('new_needs_until', $this->form(['new_too' => 1])[1]);
        $this->assertNull($this->form(['confirm_by' => '2026-12-30'])[0]['confirm_by'], 'an ordinary one has no Confirm by');
        $this->assertSame('team', $this->form([], 'team')[0]['scope']);
        $this->assertSame('audience', $this->form(['mode' => 'choose'])[1]);
    }

    public function testEditKeepsAnOldConfirmByUnlessItAsksAgain(): void
    {
        $a = (object) ['important' => 1, 'confirm_by' => '2026-12-20', 'show_until' => '2027-01-31', 'new_too' => 1, 'scope' => 'all'];
        $p = ['title' => 'T', 'body' => 'B', 'confirm_by' => '2026-12-20', 'show_until' => '2027-01-31'];
        $this->assertSame('', R::editFromPost($p, $a, false, self::NOW)[1]);
        $this->assertSame('confirm_before_send', R::editFromPost($p, $a, true, self::NOW)[1]);
        $this->assertSame('', R::editFromPost(['confirm_by' => ''] + $p, $a, true, self::NOW)[1]);
        $this->assertSame('confirm_before_send', R::editFromPost(['confirm_by' => '2026-12-21'] + $p, $a, false, self::NOW)[1], 'a new date must be ahead');
        $this->assertSame('until_before_confirm', R::editFromPost(['show_until' => '2026-12-01'] + $p, $a, false, self::NOW)[1]);
        $this->assertSame('new_needs_until', R::editFromPost(['show_until' => ''] + $p, $a, false, self::NOW)[1], 'also behind an old Confirm by');
        $this->assertSame('new_needs_until', R::editFromPost(['show_until' => '', 'confirm_by' => ''] + $p, $a, false, self::NOW)[1]);
    }

    public function testState(): void
    {
        $a = (object) ['status' => 'sent', 'show_until' => '2026-12-22'];
        $this->assertSame('live', R::state($a, '2026-12-22'), 'the last day itself is shown');
        $this->assertSame('ended', R::state($a, '2026-12-23'));
        $this->assertSame('live', R::state((object) ['status' => 'sent', 'show_until' => null], '2030-01-01'));
        foreach (['draft', 'planned', 'stopped', 'withdrawn'] as $s) $this->assertSame($s, R::state((object) ['status' => $s, 'show_until' => '2020-01-01'], '2026-12-22'));
    }

    public function testWhoMayDoWhat(): void
    {
        foreach (['see', 'edit', 'withdraw', 'plan', 'remind', 'export'] as $act) foreach (['draft', 'planned', 'stopped', 'live', 'ended', 'withdrawn'] as $st) {
            $this->assertFalse(R::may($act, '', true, $st), "no permission, own: $act $st");
            $this->assertFalse(R::may($act, 'team', false, $st), "team, someone else's: $act $st");
            $this->assertFalse(R::may($act, 'other', true, $st));
        }
        $this->assertTrue(R::may('see', 'team', true, 'live'));
        $this->assertTrue(R::may('edit', 'team', true, 'live'));
        $this->assertFalse(R::may('edit', 'all', false, 'live'), 'the text is under its writer\'s name (owner)');
        $this->assertFalse(R::may('edit', 'all', true, 'ended'));
        $this->assertTrue(R::may('withdraw', 'all', false, 'live'));
        $this->assertTrue(R::may('withdraw', 'all', false, 'planned'));
        $this->assertFalse(R::may('withdraw', 'all', true, 'withdrawn'));
        $this->assertTrue(R::may('remind', 'all', false, 'live'));
        $this->assertFalse(R::may('remind', 'all', true, 'ended'));
        $this->assertFalse(R::may('see', 'all', false, 'draft'), 'a draft is its writer\'s alone');
        $this->assertTrue(R::may('plan', 'team', true, 'draft'));
        $this->assertFalse(R::may('plan', 'all', false, 'planned'));
        $this->assertTrue(R::may('export', 'all', false, 'withdrawn'));
        $this->assertFalse(R::may('export', 'all', true, 'draft'));
        $this->assertFalse(R::may('nothing', 'all', true, 'live'));
    }

    public function testManagingAnyones(): void
    {
        $states = ['draft', 'planned', 'stopped', 'live', 'paused', 'ended', 'withdrawn'];
        $yes = ['times' => ['planned', 'live', 'paused', 'ended'], 'pause' => ['live'], 'resume' => ['paused'], 'withdraw' => ['planned', 'live', 'paused'],
            'see' => ['planned', 'stopped', 'live', 'paused', 'ended', 'withdrawn']];
        foreach ($states as $st) {
            foreach ($yes as $act => $in) foreach (['', 'team', 'all'] as $level) $this->assertSame(in_array($st, $in, true), R::may($act, $level, false, $st, true), "manage, $level, someone else's: $act $st");
            foreach (['edit', 'plan', 'remind', 'export'] as $act) foreach ([true, false] as $own) $this->assertFalse(R::may($act, '', $own, $st, true), "manage lets nobody write: $act $st");
            foreach (['times', 'pause', 'resume'] as $act) foreach (['', 'team', 'all'] as $level) foreach ([true, false] as $own) $this->assertFalse(R::may($act, $level, $own, $st), "without it: $act $level $st");
        }
        $this->assertTrue(R::may('edit', 'team', true, 'paused'), 'its writer may correct a paused one');
        $this->assertFalse(R::may('edit', 'all', false, 'paused', true));
        $this->assertTrue(R::may('withdraw', 'all', false, 'paused'));
        $this->assertTrue(R::may('export', 'all', false, 'paused'));
        $this->assertFalse(R::may('remind', 'all', true, 'paused', true));
        $this->assertTrue(R::may('see', 'team', true, 'draft', true));
        $this->assertSame('paused', R::state((object) ['status' => 'paused', 'show_until' => '2020-01-01'], '2026-12-22'));
        $this->assertFalse(R::reminderDue((object) ['status' => 'paused', 'important' => 1, 'confirm_by' => '2026-12-24', 'show_until' => null, 'round_at' => '2026-12-20 10:00:00'], '2026-12-23 10:00:00'));
    }

    public function testCorrectingAPausedOne(): void
    {
        $a = (object) ['status' => 'paused', 'important' => 1, 'new_too' => 1, 'scope' => 'all', 'confirm_by' => '2026-12-20', 'show_until' => '2026-12-21'];
        $p = ['title' => 'T', 'body' => 'B', 'confirm_by' => '2026-12-20', 'show_until' => '2026-12-21'];
        $now = '2026-12-22 10:00:00';
        $this->assertSame('', R::editFromPost($p, $a, false, $now)[1], 'its last day passed while it was paused: the text can still be corrected');
        $this->assertSame('until_before_confirm', R::editFromPost(['show_until' => '2026-12-20'] + $p, $a, false, $now)[1], 'another day already gone is not chosen');
        $this->assertSame('until_before_confirm', R::editFromPost($p, (object) (['status' => 'sent'] + (array) $a), false, $now)[1]);
        $this->assertSame('until_before_confirm', R::editFromPost(['confirm_by' => '2026-12-25'] + $p, $a, false, $now)[1]);
    }

    public function testTimesOnly(): void
    {
        $now = '2026-12-22 10:00:00';
        $plan = (object) ['status' => 'planned', 'important' => 1, 'new_too' => 0, 'send_at' => '2026-12-24 09:00:00', 'confirm_by' => '2026-12-26', 'show_until' => null];
        $p = ['send_at' => '2026-12-23T08:30', 'confirm_by' => '2026-12-25', 'show_until' => '2026-12-30', 'title' => 'x', 'status' => 'sent'];
        $this->assertSame([['confirm_by' => '2026-12-25', 'show_until' => '2026-12-30', 'send_at' => '2026-12-23 08:30:00'], ''], R::timesFromPost($p, $plan, $now), 'the times and nothing else');
        $err = static function (array $x, object $a) use ($p, $now) { return R::timesFromPost($x + $p, $a, $now)[1]; };
        $this->assertSame('send_past', $err(['send_at' => '2026-12-22T09:00'], $plan));
        $this->assertSame('date', $err(['send_at' => ''], $plan));
        $this->assertSame('date', $err(['show_until' => '2026-02-30'], $plan));
        $this->assertSame('confirm_before_send', $err(['send_at' => '2026-12-26T09:00'], $plan));
        $this->assertSame('until_before_confirm', $err(['show_until' => '2026-12-24'], $plan));
        $this->assertSame('', R::timesFromPost(['send_at' => '2026-12-24T09:00', 'confirm_by' => '2026-12-26', 'show_until' => '2026-12-28'], $plan, '2026-12-24 09:01:00')[1], 'its time just came: the other dates may still change');
        $live = (object) ['status' => 'sent', 'important' => 1, 'new_too' => 0, 'send_at' => null, 'confirm_by' => '2026-12-20', 'show_until' => '2026-12-21'];
        $this->assertSame([['confirm_by' => '2026-12-20', 'show_until' => '2026-12-30'], ''], R::timesFromPost(['confirm_by' => '2026-12-20', 'show_until' => '2026-12-30'], $live, $now), 'an ended one, later; a day already gone may stay');
        $this->assertSame('confirm_before_send', $err(['confirm_by' => '2026-12-19'], $live));
        $this->assertSame('until_before_confirm', $err(['confirm_by' => '2026-12-20', 'show_until' => '2026-12-21'], $live), 'still ended');
        $this->assertNull(R::timesFromPost(['confirm_by' => '2026-12-25', 'show_until' => ''], (object) (['important' => 0, 'confirm_by' => null] + (array) $live), $now)[0]['confirm_by'], 'an ordinary one has none');
        $this->assertSame('new_needs_until', $err(['show_until' => ''], (object) (['new_too' => 1] + (array) $live) ) ?: 'x');
    }

    public function testReminder(): void
    {
        $a = (object) ['status' => 'sent', 'important' => 1, 'confirm_by' => '2026-12-24', 'show_until' => null, 'round_at' => '2026-12-22 10:00:00'];
        $this->assertSame('2026-12-23 09:00:00', R::reminderAt('2026-12-24', '2026-12-22 10:00:00'));
        $this->assertFalse(R::reminderDue($a, '2026-12-23 08:59:59'));
        $this->assertTrue(R::reminderDue($a, '2026-12-23 09:00:00'));
        $this->assertTrue(R::reminderDue($a, '2026-12-24 12:00:00'), 'the job was late: still worth it');
        $this->assertFalse(R::reminderDue($a, '2026-12-25 09:00:00'));
        $this->assertSame('', R::reminderAt('2026-12-23', '2026-12-22 10:00:00'), 'sent the day before: no reminder the same day');
        $this->assertSame('', R::reminderAt(null, '2026-12-22 10:00:00'));
        $this->assertFalse(R::reminderDue((object) (['important' => 0] + (array) $a), '2026-12-23 09:00:00'));
        $this->assertFalse(R::reminderDue((object) (['status' => 'withdrawn'] + (array) $a), '2026-12-23 09:00:00'));
        $this->assertTrue(R::canRemind(null, self::NOW));
        $this->assertFalse(R::canRemind('2026-12-21 14:00:01', self::NOW));
        $this->assertTrue(R::canRemind('2026-12-21 14:00:00', self::NOW));
        $this->assertFalse(R::canRemind(null, self::NOW, '2026-12-22 09:00:01'), 'not within an hour of sending');
        $this->assertTrue(R::canRemind(null, self::NOW, '2026-12-22 09:00:00'));
        $this->assertFalse(R::plannedLate('2026-12-21 10:00:00', self::NOW));
        $this->assertTrue(R::plannedLate('2026-12-21 09:59:59', self::NOW));
        $this->assertSame('2027-01-01', R::addDays('2026-12-31', 1));
        $this->assertSame('2028-02-29', R::addDays('2028-03-01', -1));
    }

    public function testExcerpt(): void
    {
        $this->assertSame('a b', R::excerpt("a\n\n b"));
        $x = R::excerpt(str_repeat('word ', 60), 40);
        $this->assertSame('…', mb_substr($x, -1));
        $this->assertLessThanOrEqual(41, mb_strlen($x));
        $this->assertSame(str_repeat('ب', 140) . '…', R::excerpt(str_repeat('ب', 200)));
    }

    public function testAudience(): void
    {
        $people = [
            1 => ['user' => 11, 'dept' => 1, 'branch' => 5], 2 => ['user' => 12, 'dept' => 1, 'branch' => 6], 3 => ['user' => 13, 'dept' => 2, 'branch' => 5],
            4 => ['user' => 0, 'dept' => 1, 'branch' => 6], 5 => ['user' => 15, 'dept' => 0, 'branch' => 0],
        ];
        $all = A::clean(['mode' => 'everyone', 'people' => ['3']]);
        $this->assertSame([], $all['people'], 'everyone needs no list');
        $this->assertSame(['in' => [2, 3, 5], 'no_account' => [4]], A::resolve($all, $people, null, 1), 'the writer does not get their own');
        $c = A::clean(['mode' => 'choose', 'departments' => ['1', '1', 'x', '-4'], 'branches' => ['5'], 'people' => ['1', ['7']]]);
        $this->assertSame([[1], [5], [1]], [$c['departments'], $c['branches'], $c['people']]);
        $this->assertSame(['in' => [1, 2, 3], 'no_account' => [4]], A::resolve($c, $people, null, 0), 'in Sales and in Alexandria and by name: once');
        $this->assertSame(['in' => [2], 'no_account' => []], A::resolve($c, $people, [2, 5], 0), 'only the writer\'s own team');
        $this->assertSame(['in' => [2, 5], 'no_account' => []], A::resolve($all, $people, [2, 5], 0), 'everyone, for a team writer: their team');
        $this->assertSame(['in' => [], 'no_account' => []], A::resolve($all, $people, [], 0));
        $zero = A::clean(['mode' => 'choose', 'departments' => ['0']]);
        $this->assertFalse(A::chosen($zero));
        $this->assertSame([], A::resolve(['mode' => 'choose', 'departments' => [0], 'branches' => [0], 'people' => []], $people, null, 0)['in'], 'no department is not a department');
        $this->assertSame(['everyone' => false, 'names' => ['Sales', 'Alexandria'], 'people' => 1], A::label($c, [1 => 'Sales'], [5 => 'Alexandria']));
        $this->assertSame('everyone', A::clean('junk')['mode']);
    }

    public function testReadStats(): void
    {
        $row = static function ($active, $state, $o, $c, $d = 'Sales') { return (object) ['active' => $active, 'state' => $state, 'opened_at' => $o, 'confirmed_at' => $c, 'department' => $d]; };
        $rows = [$row(1, 'in', 'x', 'x'), $row(1, 'in', 'x', null), $row(1, 'in', null, null, null), $row(0, 'in', null, null), $row(0, 'in', 'x', 'x'), $row(1, 'no_account', null, null)];
        $this->assertSame(['total' => 4, 'done' => 2, 'opened' => 1, 'waiting' => 1, 'no_account' => 1, 'left' => 1], S::summary($rows, true));
        $this->assertSame(['total' => 4, 'done' => 3, 'opened' => 0, 'waiting' => 1, 'no_account' => 1, 'left' => 1], S::summary($rows, false), 'an ordinary one is read by opening it');
        $this->assertSame(['Sales' => ['done' => 2, 'total' => 3], '' => ['done' => 0, 'total' => 1]], S::byDepartment($rows, true));
        $this->assertSame(0, S::percent(0, 0));
        $this->assertSame(99, S::percent(199, 200), 'never 100% before everyone');
        $this->assertSame(100, S::percent(5, 5));
    }

    public function testGrants(): void
    {
        $this->assertSame([1 => 'manage', 2 => 'team_manage', 3 => 'all_manage'], G::clean([3 => 'all_manage', 1 => 'manage', 2 => 'team_manage', 4 => 'manage_all']));
        $this->assertSame(['', 'team', 'all'], [G::level(false, false, 'manage'), G::level(false, false, 'team_manage'), G::level(false, false, 'all_manage')]);
        $this->assertSame([true, true, true, false, false, false], array_map([G::class, 'manages'], ['manage', 'team_manage', 'all_manage', 'team', 'all', '']));
        $now = G::clean(['7' => 'all', '3' => 'team', '0' => 'all', '9' => 'root']);
        $this->assertSame([3 => 'team', 7 => 'all'], $now);
        $this->assertSame([5 => 'team', 7 => 'team'], G::fromPost($now, ['3' => 'remove', '7' => 'team', '8' => 'all'], 5, 'x'), 'someone not listed cannot be slipped in');
        $this->assertSame([3 => 'team', 7 => 'all'], G::fromPost($now, null, 0, ''), 'a form without them keeps them');
        $this->assertSame('all', G::level(false, true, 'all'));
        $this->assertSame('all', G::level(true, false, 'team'));
        $this->assertSame('team', G::level(false, true, ''));
        $this->assertSame('', G::level(false, false, ''));
    }

    public function testUploadRulesMoved(): void
    {
        $this->assertSame('pdf', UploadRules::sniff('%PDF-1.7'));
        $this->assertTrue(UploadRules::validKey(str_repeat('a', 32) . '.pdf'));
        $this->assertFalse(UploadRules::validKey('../' . str_repeat('a', 32) . '.pdf'));
    }
}
