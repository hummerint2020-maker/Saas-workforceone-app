<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Platform\OwnRecord;

/** Whose record it is (3.31.232, docs/tasks/own-records.md). On a site: tests/e2e_own_records.py. */
final class OwnRecordTest extends TestCase
{
    public function testARecordIsOnesOwnWhenItsUserIsThePersonActing(): void
    {
        $this->assertTrue(OwnRecord::is(7, 7));
        $this->assertFalse(OwnRecord::is(7, 8));
    }

    public function testAnEmployeeWithNoUserIsNobodysOwnAlsoWithNobodySignedIn(): void
    {
        $this->assertFalse(OwnRecord::is(0, 7));
        $this->assertFalse(OwnRecord::is(0, 0));
    }

    public function testTheMarkOfTheAuditLog(): void
    {
        $this->assertSame(' (their own record)', OwnRecord::mark(7, 7));
        $this->assertSame('', OwnRecord::mark(7, 8));
        $this->assertSame('', OwnRecord::mark(0, 0));
    }
}
