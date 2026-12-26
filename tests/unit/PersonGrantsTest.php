<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Support\PersonGrants;

/** A permission given to one person by name (3.31.220): any feature's own levels. The announcements' own: AnnouncementGrantsTest. */
final class PersonGrantsTest extends TestCase
{
    private const LEVELS = ['all', 'team'];

    public function test_only_real_people_and_levels_are_kept(): void
    {
        $this->assertSame([3 => 'team', 9 => 'all'], PersonGrants::clean(['9' => 'all', 3 => 'team', 0 => 'all', -2 => 'all', 5 => 'manage', 'x' => 'all'], self::LEVELS));
        $this->assertSame([], PersonGrants::clean('all', self::LEVELS));
        $this->assertSame([], PersonGrants::clean(false, self::LEVELS));
    }

    public function test_the_form(): void
    {
        $now = [3 => 'team', 9 => 'all', 12 => 'team'];
        $this->assertSame([3 => 'all', 12 => 'team', 20 => 'all'], PersonGrants::fromPost($now, ['3' => 'all', '9' => 'remove', '50' => 'all'], 20, 'all', self::LEVELS, 'team'));
        $this->assertSame($now, PersonGrants::fromPost($now, null, 0, 'all', self::LEVELS, 'team'), 'a form without the people changes nothing');
        $this->assertSame($now, PersonGrants::fromPost($now, ['3' => 'manage'], 0, '', self::LEVELS, 'team'), 'not one of the levels');
        $this->assertSame([7 => 'team'], PersonGrants::fromPost([], [], 7, 'manage', self::LEVELS, 'team'), 'the added one gets the usual level');
    }
}
