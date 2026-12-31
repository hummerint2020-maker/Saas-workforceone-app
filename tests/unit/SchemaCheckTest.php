<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Support\SchemaCheck;

final class SchemaCheckTest extends TestCase
{
    public function testNothingMissing(): void
    {
        $this->assertSame([], SchemaCheck::missing(SchemaCheck::TABLES, SchemaCheck::COLUMNS));
    }

    /** No month closes without them (3.31.231), so the update must have made each of them and looked whether it did. */
    public function testEveryTableOfMoneyIsOneTheUpdateLooksFor(): void
    {
        $this->assertSame([], array_values(array_diff(SchemaCheck::MONEY, SchemaCheck::TABLES)));
        $this->assertSame([], array_values(array_intersect(SchemaCheck::MONEY_MADE, SchemaCheck::TABLES)), 'made with its feature only');
    }

    public function testAMissingTableAndAColumnAnAlterDidNotAdd(): void
    {
        $tables = array_values(array_diff(SchemaCheck::TABLES, ['ews_signin_attempts']));
        $cols = SchemaCheck::COLUMNS;
        $cols['ews_time_logs'] = array_values(array_diff($cols['ews_time_logs'], ['photo_key']));
        $this->assertSame(['ews_signin_attempts', 'ews_time_logs.photo_key'], SchemaCheck::missing($tables, $cols));
    }
}
