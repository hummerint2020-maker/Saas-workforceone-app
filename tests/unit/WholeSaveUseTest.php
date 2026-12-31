<?php
use PHPUnit\Framework\TestCase;

/**
 * A leave is saved whole or not at all (3.31.227, docs/tasks/leave-atomic.md): nothing of the leave module opens a transaction by itself, so none can go on after a
 * lost connection. Behaviour: tests/e2e_leave_atomic.py.
 */
final class WholeSaveUseTest extends TestCase
{
    public function test_every_leave_transaction_goes_through_whole_save(): void
    {
        $root = dirname(__DIR__, 2) . '/workforce-one/';
        $files = array_merge((array) glob($root . 'includes/trait-leave*.php'), [$root . 'includes/trait-admin-requests.php'], (array) glob($root . 'src/Leave/*.php'), (array) glob($root . 'src/Leave/Data/*.php'));
        $this->assertGreaterThan(20, count($files));
        foreach ($files as $f) {
            $code = '';
            foreach (token_get_all((string) file_get_contents((string) $f)) as $t) if (!is_array($t) || !in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) $code .= is_array($t) ? $t[1] : $t;
            $own = basename((string) $f) === 'WordPressLeaveLimitStore.php' ? 1 : 0;   // steady() asks whether a transaction keeps its connection, and writes nothing
            $this->assertSame($own, substr_count($code, 'START TRANSACTION'), (string) $f);
            $this->assertStringNotContainsString("'COMMIT'", $code, (string) $f);
        }
    }

    /** Each save says what it saves, so one nobody can be sure of is written down with its number. */
    public function test_every_leave_save_says_which_request_it_is(): void
    {
        $root = dirname(__DIR__, 2) . '/workforce-one/';
        $saves = 0;
        foreach (['includes/trait-leave.php', 'includes/trait-leave-files.php', 'includes/trait-admin-requests.php', 'src/Leave/HolidayRefundService.php', 'src/Leave/LeaveReturnService.php', 'includes/trait-leave-admin.php'] as $f) {
            $code = (string) file_get_contents($root . $f);
            foreach (preg_split('/(?:leave_transaction|leave_transaction_result|->run)\(function/', $code) as $i => $part) {
                if (!$i) continue;
                $saves++;
                $this->assertMatchesRegularExpression('/->about\(|leave_insert_request\(/', substr($part, 0, 420), $f . ' save ' . $i);
            }
        }
        $this->assertGreaterThan(12, $saves);
    }

    /** Advances and payroll too (3.31.231, docs/tasks/money-atomic.md); behaviour: tests/e2e_money_atomic.py. */
    public function test_every_save_of_money_goes_through_whole_save(): void
    {
        $root = dirname(__DIR__, 2) . '/workforce-one/';
        $files = array_merge([$root . 'includes/trait-advances.php', $root . 'includes/trait-payroll.php'], (array) glob($root . 'src/Payroll/*.php'));
        $this->assertGreaterThan(5, count($files));
        foreach ($files as $f) {
            $code = (string) file_get_contents((string) $f);
            foreach (['START TRANSACTION', "'COMMIT'", "'ROLLBACK'"] as $sql) $this->assertStringNotContainsString($sql, $code, (string) $f);
            // What a write answers is always looked at: none stands by itself on a line, or right after a brace or a semicolon.
            $this->assertDoesNotMatchRegularExpression('/(?:^|[;{}])\s*\$wpdb->(?:insert|update|delete|replace|query)\(/m', $code, (string) $f);
        }
        foreach (['trait-advances.php' => 4, 'trait-payroll.php' => 3] as $f => $n) {
            $code = (string) file_get_contents($root . 'includes/' . $f);
            $this->assertSame($n, substr_count($code, '$save->run('), $f);
            foreach (array_slice(explode('$save->run(', $code), 1) as $i => $part) $this->assertStringContainsString('$save->about(', substr($part, 0, 620), $f . ' save ' . $i);
            // One statement by itself says whose it is too (payroll_adjust_locked() is given its statement by the bonus and the removal).
            foreach (array_slice(preg_split('/\$save->one\((?!\$write)|payroll_adjust_locked\(\S+,(?=function)/', $code) ?: [], 1) as $i => $part) $this->assertStringContainsString('->about(', substr($part, 0, 160), $f . ' one ' . $i);
        }
    }
}
