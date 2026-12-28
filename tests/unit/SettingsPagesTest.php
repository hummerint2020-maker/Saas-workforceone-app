<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Settings\NotificationSettings as N;
use WorkforceOne\Settings\RolePermissions as R;

final class SettingsPagesTest extends TestCase
{
    public function testMatrixFromPost(): void
    {
        $m = R::fromPost(['a' => ['x' => '1']], ['a', 'b'], ['x', 'y']);
        $this->assertSame(['a' => ['x' => true, 'y' => false], 'b' => ['x' => false, 'y' => false]], $m);
    }

    public function testDesiredState(): void
    {
        $this->assertFalse(R::desired(['x' => false], ['x' => true], 'x', true), 'the saved matrix wins');
        $this->assertFalse(R::desired(null, ['x' => false], 'x', true), 'a legacy explicit false means off');
        $this->assertTrue(R::desired(null, [], 'x', true), 'otherwise the default');
    }

    public function testLockout(): void
    {
        $m = ['ews_administrator' => ['ews_manage_roles' => false], 'ews_manager' => ['ews_manage_roles' => false]];
        $this->assertTrue(R::locksOut($m, ['ews_administrator'], false));
        $this->assertFalse(R::locksOut($m, ['ews_administrator'], true), 'WordPress administrators always keep access');
        $this->assertFalse(R::locksOut($m, ['subscriber'], false), 'not managing roles through EWS roles');
        $m['ews_manager']['ews_manage_roles'] = true;
        $this->assertFalse(R::locksOut($m, ['ews_administrator', 'ews_manager'], false), 'another held role keeps it');
    }

    public function testAppliedAndDifferences(): void
    {
        $roles = ['administrator' => ['name' => 'A', 'capabilities' => ['x' => true]], 'ews_a' => ['name' => 'EWS A', 'capabilities' => ['read' => true, 'x' => true, 'y' => false]]];
        $m = ['ews_a' => ['x' => false, 'y' => false, 'z' => true], 'ews_gone' => ['x' => true, 'y' => false]];
        $new = R::applied($roles, $m);
        $this->assertSame(['read' => true, 'z' => true], $new['ews_a']['capabilities'], 'off is removed, never stored as false; the rest stays');
        $this->assertSame($roles['administrator'], $new['administrator']);
        $this->assertArrayNotHasKey('ews_gone', $new, 'a role is not created');
        $this->assertSame(['ews_a' => ['x', 'z']], R::differences($m, $roles), 'a deleted role is left out');
        $this->assertSame([], R::differences($m, $new));
    }

    public function testRememberedAfterARefusedSave(): void
    {
        $roles = ['ews_a' => ['name' => 'EWS A', 'capabilities' => ['x' => true]]];
        $m = ['ews_a' => ['x' => false, 'z' => true, 'k' => false], 'ews_gone' => ['x' => true, 'z' => true, 'y' => false]];
        $refused = R::refused($m, ['ews_a' => ['x' => true, 'z' => true, 'k' => false], 'ews_gone' => ['x' => false, 'z' => true, 'y' => false]], $roles);
        $this->assertSame(['ews_a' => ['x', 'z'], 'ews_gone' => ['x']], $refused, 'a deleted role: only what the person changed');
        $this->assertSame(['ews_a' => ['z']], R::shown($refused, ['z' => 'Z', 'k' => 'K']));
        $got = R::remembered($m, $refused);
        $this->assertSame(['x' => true, 'z' => false, 'k' => false], $got['ews_a'], 'what the role holds');
        $this->assertSame(['x' => false, 'z' => true, 'y' => false], $got['ews_gone'], 'the earlier choice');
    }

    public function testRefusedInTheAddress(): void
    {
        $roles = ['ews_a' => ['name' => 'EWS A'], 'ews_b' => ['name' => 'EWS B']];
        $caps = ['x' => 'View X', 'y' => 'Manage Y'];
        $packed = R::pack(['ews_a' => ['x', 'y'], 'ews_b' => ['y']]);
        $this->assertSame('ews_a.x,ews_a.y,ews_b.y', $packed);
        $list = R::unpack($packed . ',nobody.x,ews_a.<b>,x', $roles, $caps);
        $this->assertSame('EWS A: View X, Manage Y; EWS B: Manage Y', R::describe($list, $roles, $caps));
        $this->assertSame('', R::describe(R::unpack('', $roles, $caps), $roles, $caps));
        $this->assertSame('ews_a.x', R::pack(['ews_a' => ['x', 'y']], 1));
    }

    public function testNotificationValues(): void
    {
        $this->assertSame(30, N::retention('30'));
        $this->assertSame(90, N::retention(12));
        $this->assertSame(0, N::retention(0));
        $this->assertSame('mailto:ops@example.com', N::vapidSubject(' mailto:ops@example.com '));
        $this->assertSame('https://example.com', N::vapidSubject('https://example.com'));
        $this->assertNull(N::vapidSubject('http://example.com'));
        $this->assertNull(N::vapidSubject('not a subject'));
        $p = N::policy(['a' => ['mandatory' => 1], 'b' => ['in_app' => 1, 'push' => 1]], ['a', 'b', 'c']);
        $this->assertSame(['in_app' => 0, 'push' => 1, 'mandatory' => 1], $p['a']);
        $this->assertSame(['in_app' => 1, 'push' => 1, 'mandatory' => 0], $p['b']);
        $this->assertSame(['in_app' => 0, 'push' => 0, 'mandatory' => 0], $p['c']);
    }
}
